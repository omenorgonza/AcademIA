<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Tutoring\TutorBudget;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

/**
 * Atomic family-wide reservations. A remote adapter must also enforce its
 * own timeout, actual token limits, reconciliation, and spending controls.
 */
final readonly class DbalTutorBudget implements TutorBudget
{
    public const DAILY_TOKENS = 100000;
    public const DAILY_CENTS = 1000;

    public function __construct(private Connection $db)
    {
    }

    public function reserve(string $actorId, string $familyId, int $maxTokens, int $maxCents): bool
    {
        if ($maxTokens < 1 || $maxTokens > 8192 || $maxCents < 1 || $maxCents > 100) {
            throw new InvalidArgumentException('Invalid cost reservation envelope.');
        }

        $row = $this->db->fetchOne(
            "INSERT INTO tutor_daily_budget (family_id, budget_date, reserved_tokens, reserved_cents)
             SELECT m.family_id, (NOW() AT TIME ZONE 'UTC')::date, :tokens, :cents
               FROM family_membership m
               INNER JOIN app_user u ON u.id = m.user_id
              WHERE m.family_id = :family AND m.user_id = :actor
                AND m.role = 'guardian' AND m.is_active = TRUE AND u.is_active = TRUE
             ON CONFLICT (family_id, budget_date)
             DO UPDATE SET reserved_tokens = tutor_daily_budget.reserved_tokens + EXCLUDED.reserved_tokens,
                           reserved_cents = tutor_daily_budget.reserved_cents + EXCLUDED.reserved_cents
              WHERE tutor_daily_budget.reserved_tokens + EXCLUDED.reserved_tokens <= :maxTokens
                AND tutor_daily_budget.reserved_cents + EXCLUDED.reserved_cents <= :maxCents
                AND EXISTS (
                    SELECT 1 FROM family_membership m
                    INNER JOIN app_user u ON u.id = m.user_id
                     WHERE m.family_id = EXCLUDED.family_id AND m.user_id = :actorConflict
                       AND m.role = 'guardian' AND m.is_active = TRUE AND u.is_active = TRUE
                )
             RETURNING reserved_cents",
            [
                'family' => $familyId,
                'actor' => $actorId,
                'actorConflict' => $actorId,
                'tokens' => $maxTokens,
                'cents' => $maxCents,
                'maxTokens' => self::DAILY_TOKENS,
                'maxCents' => self::DAILY_CENTS,
            ],
        );

        return $row !== false;
    }
}
