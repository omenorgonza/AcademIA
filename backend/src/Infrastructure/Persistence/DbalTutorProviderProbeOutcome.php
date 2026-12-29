<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Tutoring\TutorProviderProbeOutcome;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

/**
 * Fail-closed, transactionally correlated recovery feedback.
 *
 * Generic legacy circuit feedback cannot resolve an outstanding probe.
 */
final readonly class DbalTutorProviderProbeOutcome implements TutorProviderProbeOutcome
{
    private const KEY_PATTERN = '/\A[a-z0-9][a-z0-9._-]{0,63}\z/D';
    private const UUID_PATTERN = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/iD';

    public function __construct(private Connection $db)
    {
    }

    public function resolve(string $providerKey, string $leaseId, bool $success): bool
    {
        if (preg_match(self::KEY_PATTERN, $providerKey) !== 1
            || preg_match(self::UUID_PATTERN, $leaseId) !== 1) {
            throw new InvalidArgumentException('Invalid provider probe.');
        }

        return $this->db->transactional(function () use ($providerKey, $leaseId, $success): bool {
            // Serializes resolution with acquisition and duplicate/stale resolutions.
            $circuit = $this->db->fetchAssociative(
                'SELECT probe_lease_id FROM tutor_provider_circuit
                 WHERE provider_key = :key FOR UPDATE',
                ['key' => $providerKey],
            );
            if ($circuit === false || $circuit['probe_lease_id'] === null
                || strtolower((string) $circuit['probe_lease_id']) !== strtolower($leaseId)) {
                return false;
            }

            // After the signal deadline the probe already counts as failed (SPEC-041).
            $belongsToProvider = $this->db->fetchOne(
                'SELECT lease_id FROM tutor_provider_lease
                 WHERE lease_id = :id AND provider_key = :key
                   AND acquired_at > NOW() - ' . DbalTutorProviderLease::PROBE_SIGNAL_DEADLINE,
                ['id' => $leaseId, 'key' => $providerKey],
            );
            if ($belongsToProvider === false) {
                return false;
            }

            if ($success) {
                $this->db->executeStatement(
                    'UPDATE tutor_provider_circuit
                     SET consecutive_failures = 0,
                         blocked_until = NULL,
                         probe_lease_id = NULL
                     WHERE provider_key = :key',
                    ['key' => $providerKey],
                );
            } else {
                $this->db->executeStatement(
                    "UPDATE tutor_provider_circuit
                     SET consecutive_failures = 3,
                         blocked_until = NOW() + INTERVAL '60 seconds',
                         last_failure_at = NOW(),
                         probe_lease_id = NULL
                     WHERE provider_key = :key",
                    ['key' => $providerKey],
                );
            }

            return true;
        });
    }
}
