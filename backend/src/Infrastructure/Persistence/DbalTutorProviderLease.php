<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Tutoring\TutorProviderLease;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

/**
 * PostgreSQL advisory concurrency gate. Does not call or cancel any network API.
 * All acquisitions for one provider serialize via the circuit row lock.
 */
final readonly class DbalTutorProviderLease implements TutorProviderLease
{
    private const KEY_PATTERN = '/\A[a-z0-9][a-z0-9._-]{0,63}\z/D';
    private const UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/iD';

    public function __construct(private Connection $db)
    {
    }

    public function acquire(string $providerKey, string $leaseId): bool
    {
        self::validate($providerKey, $leaseId);

        return $this->db->transactional(function () use ($providerKey, $leaseId): bool {
            $this->db->executeStatement(
                'INSERT INTO tutor_provider_circuit (provider_key)
                 VALUES (:key) ON CONFLICT (provider_key) DO NOTHING',
                ['key' => $providerKey],
            );

            $circuit = $this->db->fetchAssociative(
                'SELECT consecutive_failures,
                        blocked_until IS NOT NULL AND blocked_until > NOW() AS blocked,
                        blocked_until IS NOT NULL AND blocked_until <= NOW() AS cooled,
                        probe_lease_id
                   FROM tutor_provider_circuit WHERE provider_key = :key FOR UPDATE',
                ['key' => $providerKey],
            );

            if ($circuit === false || self::isTrue($circuit['blocked'])) {
                return false;
            }

            $halfOpen = (int) $circuit['consecutive_failures'] === 3
                && self::isTrue($circuit['cooled']);
            if ($halfOpen && $circuit['probe_lease_id'] !== null) {
                // A released/expired probe is still unresolved until circuit feedback arrives.
                return false;
            }
            $limit = $halfOpen ? 1 : 2;

            $active = (int) $this->db->fetchOne(
                "SELECT count(*) FROM tutor_provider_lease
                  WHERE provider_key = :key AND state = 'active' AND expires_at > NOW()",
                ['key' => $providerKey],
            );
            if ($active >= $limit) {
                return false;
            }

            // Keep expired rows for duplicate-ID detection; do not resurrect leases.
            $inserted = $this->db->fetchOne(
                "INSERT INTO tutor_provider_lease (lease_id, provider_key, expires_at)
                 VALUES (:id, :key, NOW() + INTERVAL '15 seconds')
                 ON CONFLICT (lease_id) DO NOTHING RETURNING lease_id",
                ['id' => $leaseId, 'key' => $providerKey],
            );

            if ($inserted === false) {
                return false;
            }

            if ($halfOpen) {
                $this->db->executeStatement(
                    'UPDATE tutor_provider_circuit SET probe_lease_id = :lease
                      WHERE provider_key = :key',
                    ['lease' => $leaseId, 'key' => $providerKey],
                );
            }

            return true;
        });
    }

    public function release(string $providerKey, string $leaseId): bool
    {
        self::validate($providerKey, $leaseId);

        // No need to decrement a global counter: only unexpired active rows count.
        $released = $this->db->fetchOne(
            "UPDATE tutor_provider_lease
                SET state = 'released', released_at = NOW()
              WHERE lease_id = :id AND provider_key = :key AND state = 'active'
             RETURNING lease_id",
            ['id' => $leaseId, 'key' => $providerKey],
        );

        if ($released !== false) {
            return true;
        }

        $state = $this->db->fetchOne(
            'SELECT state FROM tutor_provider_lease
             WHERE lease_id = :id AND provider_key = :key',
            ['id' => $leaseId, 'key' => $providerKey],
        );

        return $state === 'released';
    }

    private static function validate(string $providerKey, string $leaseId): void
    {
        if (preg_match(self::KEY_PATTERN, $providerKey) !== 1
            || preg_match(self::UUID_PATTERN, $leaseId) !== 1) {
            throw new InvalidArgumentException('Invalid provider lease.');
        }
    }

    private static function isTrue(mixed $value): bool
    {
        return in_array($value, [true, 't', '1', 1], true);
    }
}
