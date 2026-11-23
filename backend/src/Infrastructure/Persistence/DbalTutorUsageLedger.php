<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Tutoring\TutorUsageLedger;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

/**
 * Internal DBAL accounting. The former TutorBudget stays unchanged.
 * This class has no HTTP controller or remote provider configuration.
 */
final readonly class DbalTutorUsageLedger implements TutorUsageLedger
{
    private const OPERATION_UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/iD';

    public function __construct(private Connection $db)
    {
    }

    public function reserve(
        string $operationId,
        string $actorId,
        string $familyId,
        int $maxTokens,
        int $maxCents,
    ): bool {
        if (preg_match(self::OPERATION_UUID, $operationId) !== 1
            || $maxTokens < 1 || $maxTokens > 8192
            || $maxCents < 1 || $maxCents > 100) {
            throw new InvalidArgumentException('Invalid reservation envelope.');
        }

        return $this->db->transactional(function () use (
            $operationId,
            $actorId,
            $familyId,
            $maxTokens,
            $maxCents,
        ): bool {
            // The caller is never allowed to claim a guardian role.
            $authorized = $this->db->fetchOne(
                "SELECT 1 FROM family_membership m
                   JOIN app_user u ON u.id = m.user_id
                  WHERE m.family_id = :family AND m.user_id = :actor
                    AND m.role = 'guardian' AND m.is_active = TRUE AND u.is_active = TRUE",
                ['family' => $familyId, 'actor' => $actorId],
            );
            if ($authorized === false) {
                return false;
            }

            // One UTC date per transaction and no reliance on a client-side clock.
            $date = $this->db->fetchOne("SELECT (NOW() AT TIME ZONE 'UTC')::date");
            $this->db->executeStatement(
                'INSERT INTO tutor_daily_budget (family_id, budget_date)
                 VALUES (:family, :day) ON CONFLICT (family_id, budget_date) DO NOTHING',
                ['family' => $familyId, 'day' => $date],
            );

            // All operations for this family/day serialize at the same row.
            $budget = $this->db->fetchAssociative(
                'SELECT reserved_tokens, reserved_cents FROM tutor_daily_budget
                 WHERE family_id = :family AND budget_date = :day FOR UPDATE',
                ['family' => $familyId, 'day' => $date],
            );
            if ($budget === false
                || (int) $budget['reserved_tokens'] + $maxTokens > DbalTutorBudget::DAILY_TOKENS
                || (int) $budget['reserved_cents'] + $maxCents > DbalTutorBudget::DAILY_CENTS) {
                return false;
            }

            // The unique operation ID provides fail-closed retry semantics:
            // duplicate dispatch attempts return false and never consume twice.
            $inserted = $this->db->fetchOne(
                "INSERT INTO tutor_budget_operation
                    (operation_id, family_id, guardian_id, budget_date, reserved_tokens, reserved_cents)
                 VALUES (:id, :family, :actor, :day, :tokens, :cents)
                 ON CONFLICT (operation_id) DO NOTHING RETURNING operation_id",
                [
                    'id' => $operationId, 'family' => $familyId, 'actor' => $actorId,
                    'day' => $date, 'tokens' => $maxTokens, 'cents' => $maxCents,
                ],
            );
            if ($inserted === false) {
                return false;
            }

            $this->db->executeStatement(
                'UPDATE tutor_daily_budget
                    SET reserved_tokens = reserved_tokens + :tokens,
                        reserved_cents = reserved_cents + :cents
                  WHERE family_id = :family AND budget_date = :day',
                ['tokens' => $maxTokens, 'cents' => $maxCents, 'family' => $familyId, 'day' => $date],
            );

            return true;
        });
    }

    public function settle(
        string $operationId,
        string $actorId,
        string $familyId,
        int $actualTokens,
        int $actualCents,
    ): bool {
        if (preg_match(self::OPERATION_UUID, $operationId) !== 1
            || $actualTokens < 0 || $actualCents < 0) {
            throw new InvalidArgumentException('Invalid settlement.');
        }

        return $this->db->transactional(function () use (
            $operationId,
            $actorId,
            $familyId,
            $actualTokens,
            $actualCents,
        ): bool {
            // Lock budget before operation to maintain the same lock order as reserve().
            $operation = $this->db->fetchAssociative(
                'SELECT family_id, guardian_id, budget_date FROM tutor_budget_operation
                 WHERE operation_id = :id',
                ['id' => $operationId],
            );
            if ($operation === false
                || $operation['family_id'] !== $familyId
                || $operation['guardian_id'] !== $actorId) {
                return false;
            }

            $budget = $this->db->fetchAssociative(
                'SELECT reserved_tokens, reserved_cents FROM tutor_daily_budget
                 WHERE family_id = :family AND budget_date = :day FOR UPDATE',
                ['family' => $familyId, 'day' => $operation['budget_date']],
            );
            if ($budget === false) {
                return false;
            }

            $record = $this->db->fetchAssociative(
                'SELECT status, reserved_tokens, reserved_cents, actual_tokens, actual_cents
                 FROM tutor_budget_operation WHERE operation_id = :id FOR UPDATE',
                ['id' => $operationId],
            );
            if ($record === false
                || $actualTokens > (int) $record['reserved_tokens']
                || $actualCents > (int) $record['reserved_cents']) {
                return false;
            }

            if ($record['status'] === 'settled') {
                return (int) $record['actual_tokens'] === $actualTokens
                    && (int) $record['actual_cents'] === $actualCents;
            }

            // Retain measured usage; release only the unused reservation.
            // Never refund unknown costs after a timeout or ambiguous response.
            $this->db->executeStatement(
                'UPDATE tutor_daily_budget
                    SET reserved_tokens = reserved_tokens - :tokens,
                        reserved_cents = reserved_cents - :cents
                  WHERE family_id = :family AND budget_date = :day',
                [
                    'tokens' => (int) $record['reserved_tokens'] - $actualTokens,
                    'cents' => (int) $record['reserved_cents'] - $actualCents,
                    'family' => $familyId, 'day' => $operation['budget_date'],
                ],
            );
            $this->db->executeStatement(
                "UPDATE tutor_budget_operation
                    SET status = 'settled', actual_tokens = :tokens,
                        actual_cents = :cents, settled_at = NOW()
                  WHERE operation_id = :id",
                ['id' => $operationId, 'tokens' => $actualTokens, 'cents' => $actualCents],
            );

            return true;
        });
    }
}
