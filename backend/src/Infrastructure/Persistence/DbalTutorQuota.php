<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Tutoring\TutorQuota;
use Doctrine\DBAL\Connection;

/**
 * PostgreSQL atomic upsert with active guardian authorization.
 * The 20-request cap is a demo safety boundary, not billing or LLM token accounting.
 */
final readonly class DbalTutorQuota implements TutorQuota
{
    public function __construct(private Connection $db)
    {
    }

    public function consume(string $actorId, string $familyId): bool
    {
        // Single statement guarantees authorization and limit under concurrency.
        // ON CONFLICT UPDATE takes a row lock, preventing simultaneous overconsumption.
        $used = $this->db->fetchOne(
            "INSERT INTO tutor_daily_usage (family_id, guardian_id, usage_date, request_count)
             SELECT m.family_id, m.user_id, CURRENT_DATE, 1
               FROM family_membership m
               INNER JOIN app_user u ON u.id = m.user_id
              WHERE m.family_id = :family AND m.user_id = :actor
                AND m.role = 'guardian' AND m.is_active = TRUE AND u.is_active = TRUE
             ON CONFLICT (family_id, guardian_id, usage_date)
             DO UPDATE SET request_count = tutor_daily_usage.request_count + 1
               WHERE tutor_daily_usage.request_count < 20
                 AND EXISTS (
                     SELECT 1 FROM family_membership m
                     INNER JOIN app_user u ON u.id = m.user_id
                     WHERE m.family_id = EXCLUDED.family_id AND m.user_id = EXCLUDED.guardian_id
                       AND m.role = 'guardian' AND m.is_active = TRUE AND u.is_active = TRUE
                 )
             RETURNING request_count",
            ['actor' => $actorId, 'family' => $familyId],
        );

        return $used !== false;
    }
}
