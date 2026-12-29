<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Tutoring\TutorProviderLeaseRetention;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use InvalidArgumentException;

/**
 * Deletes old lease rows. Their IDs stay in tutor_provider_lease_id, so they are never reused.
 * Lease rows hold no family, student, prompt or response data.
 */
final readonly class DbalTutorProviderLeaseRetention implements TutorProviderLeaseRetention
{
    public const MIN_DAYS = 1;
    public const MAX_DAYS = 365;

    public function __construct(private Connection $db)
    {
    }

    public function purgeOlderThan(int $days): int
    {
        if ($days < self::MIN_DAYS || $days > self::MAX_DAYS) {
            throw new InvalidArgumentException('Lease retention must be within 1..365 days.');
        }

        // Registers the IDs in the same statement, covering rows from before the registry.
        return (int) $this->db->fetchOne(
            'WITH purged AS (
                 DELETE FROM tutor_provider_lease l
                  WHERE l.acquired_at < NOW() - make_interval(days => CAST(:days AS integer))
                    AND l.expires_at < NOW()
                    AND NOT EXISTS (
                        SELECT 1 FROM tutor_provider_circuit c WHERE c.probe_lease_id = l.lease_id)
              RETURNING l.lease_id, l.provider_key
             ), registered AS (
                 INSERT INTO tutor_provider_lease_id (lease_id, provider_key)
                 SELECT lease_id, provider_key FROM purged
                 ON CONFLICT (lease_id) DO NOTHING
             )
             SELECT count(*) FROM purged',
            ['days' => $days],
            ['days' => ParameterType::INTEGER],
        );
    }
}
