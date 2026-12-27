<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Exercises\ExerciseAllowance;
use Doctrine\DBAL\Connection;

/**
 * One transaction: active student check, per-student quota and family budget envelope.
 * A refusal rolls everything back. The offline provider spends nothing; this guards a future one.
 */
final readonly class DbalExerciseAllowance implements ExerciseAllowance
{
    public const DAILY_EXERCISES = 10;
    public const ENVELOPE_TOKENS = 2048;
    public const ENVELOPE_CENTS = 5;

    public function __construct(private Connection $db)
    {
    }

    public function reserve(string $studentUserId, bool $newExercise): string
    {
        $this->db->beginTransaction();
        try {
            $result = $this->attempt($studentUserId, $newExercise);
            $result === self::GRANTED ? $this->db->commit() : $this->db->rollBack();

            return $result;
        } catch (\Throwable $exception) {
            if ($this->db->isTransactionActive()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    private function attempt(string $userId, bool $newExercise): string
    {
        // Same lock order as every family mutation: family row first.
        $familyId = $this->db->fetchOne('SELECT family_id FROM student_access_account WHERE user_id = :user', ['user' => $userId]);
        if ($familyId === false
            || $this->db->fetchOne('SELECT id FROM family WHERE id = :id FOR UPDATE', ['id' => $familyId]) === false) {
            return self::DENIED;
        }
        $context = $this->db->fetchAssociative(DbalStudentSessionRepository::CONTEXT, ['user' => $userId]);
        if ($context === false) {
            return self::DENIED;
        }
        $params = ['family' => $context['family_id'], 'student' => $context['student_id']];

        if ($newExercise && $this->db->fetchOne(
            "INSERT INTO tutor_exercise_usage (family_id, student_id, usage_date, request_count)
             VALUES (:family, :student, (NOW() AT TIME ZONE 'UTC')::date, 1)
             ON CONFLICT (family_id, student_id, usage_date)
             DO UPDATE SET request_count = tutor_exercise_usage.request_count + 1
              WHERE tutor_exercise_usage.request_count < :limit
             RETURNING request_count",
            $params + ['limit' => self::DAILY_EXERCISES],
        ) === false) {
            return self::QUOTA;
        }

        // Shares the family-wide ceiling of SPEC-022 with the guardian tutor.
        $reserved = $this->db->fetchOne(
            "INSERT INTO tutor_daily_budget (family_id, budget_date, reserved_tokens, reserved_cents)
             VALUES (:family, (NOW() AT TIME ZONE 'UTC')::date, :tokens, :cents)
             ON CONFLICT (family_id, budget_date)
             DO UPDATE SET reserved_tokens = tutor_daily_budget.reserved_tokens + EXCLUDED.reserved_tokens,
                           reserved_cents = tutor_daily_budget.reserved_cents + EXCLUDED.reserved_cents
              WHERE tutor_daily_budget.reserved_tokens + EXCLUDED.reserved_tokens <= :maxTokens
                AND tutor_daily_budget.reserved_cents + EXCLUDED.reserved_cents <= :maxCents
             RETURNING reserved_cents",
            ['family' => $context['family_id'], 'tokens' => self::ENVELOPE_TOKENS, 'cents' => self::ENVELOPE_CENTS,
                'maxTokens' => DbalTutorBudget::DAILY_TOKENS, 'maxCents' => DbalTutorBudget::DAILY_CENTS],
        );

        return $reserved === false ? self::BUDGET : self::GRANTED;
    }
}
