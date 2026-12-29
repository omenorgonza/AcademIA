<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Tutoring\TutorCircuitBreaker;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

/**
 * Persistent circuit breaker. The provider key contains no tenant or student data.
 * After three successive failures, block for 60 seconds. A leased recovery
 * probe remains latched until feedback arrives or its signal deadline passes
 * (then it counts as failed; see DbalTutorProviderLease). A successful response resets
 * the counter; a failed probe renews the cooldown.
 *
 * This is NOT a network timeout. Generic provider-only feedback deliberately
 * cannot resolve a latched recovery probe: use TutorProviderProbeOutcome with
 * the exact lease ID. Remote transport remains disabled.
 */
final readonly class DbalTutorCircuitBreaker implements TutorCircuitBreaker
{
    public function __construct(private Connection $db)
    {
    }

    public function canAttempt(string $providerKey): bool
    {
        self::validateKey($providerKey);
        // A silent probe blocks only until its deadline plus cooldown (SPEC-041, A-05).
        $blocked = $this->db->fetchOne(
            'SELECT (c.blocked_until IS NOT NULL AND c.blocked_until > NOW())
                    OR (c.probe_lease_id IS NOT NULL
                        AND COALESCE(l.acquired_at + ' . DbalTutorProviderLease::PROBE_SILENT_REOPEN . ',
                            NOW()) > NOW())
               FROM tutor_provider_circuit c
               LEFT JOIN tutor_provider_lease l ON l.lease_id = c.probe_lease_id
              WHERE c.provider_key = :key',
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
                     probe_lease_id = NULL
             WHERE tutor_provider_circuit.probe_lease_id IS NULL",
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
                     probe_lease_id = NULL
             WHERE tutor_provider_circuit.probe_lease_id IS NULL",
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
