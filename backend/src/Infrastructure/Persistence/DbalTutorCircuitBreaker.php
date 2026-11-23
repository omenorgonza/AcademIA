<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Tutoring\TutorCircuitBreaker;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

/**
 * Persistent circuit breaker. The provider key contains no tenant or student data.
 * After three successive failures, block for 60 seconds. When cooldown passes,
 * requests may retry; a successful response resets the counter.
 *
 * This is a readiness building block, NOT a network timeout or a half-open
 * single-probe implementation. The remote adapter must enforce both.
 */
final readonly class DbalTutorCircuitBreaker implements TutorCircuitBreaker
{
    public function __construct(private Connection $db)
    {
    }

    public function canAttempt(string $providerKey): bool
    {
        self::validateKey($providerKey);
        $blocked = $this->db->fetchOne(
            'SELECT blocked_until IS NOT NULL AND blocked_until > NOW()
             FROM tutor_provider_circuit WHERE provider_key = :key',
            ['key' => $providerKey],
        );

        return !in_array($blocked, [true, 't', '1', 1], true);
    }

    public function reportFailure(string $providerKey): void
    {
        self::validateKey($providerKey);
        $this->db->executeStatement(
            "INSERT INTO tutor_provider_circuit
                (provider_key, consecutive_failures, blocked_until, last_failure_at)
             VALUES (:key, 1, NULL, NOW())
             ON CONFLICT (provider_key) DO UPDATE
                 SET consecutive_failures =
                     CASE WHEN tutor_provider_circuit.probe_lease_id IS NOT NULL
                         THEN 3
                         WHEN tutor_provider_circuit.blocked_until <= NOW()
                         THEN 1
                         ELSE LEAST(3, tutor_provider_circuit.consecutive_failures + 1)
                     END,
                     blocked_until =
                     CASE WHEN tutor_provider_circuit.blocked_until > NOW()
                         THEN tutor_provider_circuit.blocked_until
                         WHEN tutor_provider_circuit.probe_lease_id IS NOT NULL
                         THEN NOW() + INTERVAL '60 seconds'
                         WHEN tutor_provider_circuit.blocked_until <= NOW()
                         THEN NULL
                         WHEN tutor_provider_circuit.consecutive_failures >= 2
                         THEN NOW() + INTERVAL '60 seconds'
                         ELSE NULL END,
                     last_failure_at = NOW(),
                     probe_lease_id = NULL",
            ['key' => $providerKey],
        );
    }

    public function reportSuccess(string $providerKey): void
    {
        self::validateKey($providerKey);
        $this->db->executeStatement(
            "INSERT INTO tutor_provider_circuit (provider_key)
             VALUES (:key)
             ON CONFLICT (provider_key) DO UPDATE
                 SET consecutive_failures = 0, blocked_until = NULL,
                     probe_lease_id = NULL",
            ['key' => $providerKey],
        );
    }

    private static function validateKey(string $providerKey): void
    {
        if (!preg_match('/\A[a-z0-9][a-z0-9._-]{0,63}\z/D', $providerKey)) {
            throw new InvalidArgumentException('Invalid provider key.');
        }
    }
}
