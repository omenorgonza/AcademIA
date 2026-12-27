<?php

declare(strict_types=1);

namespace AcademIA\Progress;

use InvalidArgumentException;

/** SPEC-030: progress of a synthetic student and guardian review of automatic corrections. */
final readonly class ProgressService
{
    public const MAX_COMMENT = 500;
    public const DECISIONS = ['confirmed', 'overridden'];
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D';

    public function __construct(private ProgressRepository $repository)
    {
    }

    /** @return array<string,mixed>|null the student's own progress, without guardian notes */
    public function forStudent(string $studentUserId): ?array
    {
        $facts = $this->repository->studentFacts($studentUserId);

        return $facts === null ? null : ProgressAggregator::summarize($facts['exercises'], $facts['activities'], false);
    }

    /** @return array<string,mixed>|null only an active guardian of the family of a demo student */
    public function forGuardian(string $actorId, string $familyId, string $studentId): ?array
    {
        if (!self::uuids($familyId, $studentId)) {
            return null;
        }
        $facts = $this->repository->guardianFacts($actorId, strtolower($familyId), strtolower($studentId));

        return $facts === null ? null : ProgressAggregator::summarize($facts['exercises'], $facts['activities'], true);
    }

    /**
     * @param array<string,mixed> $input {"decision": confirmed|overridden, "comment"?: text}; overriding needs a comment
     * @throws ReviewLimitReached
     */
    public function review(string $actorId, string $familyId, string $studentId, string $exerciseId, array $input): ?string
    {
        $keys = array_keys($input);
        sort($keys);
        if (($keys !== ['decision'] && $keys !== ['comment', 'decision'])
            || !in_array($input['decision'], self::DECISIONS, true)) {
            throw new InvalidArgumentException('Invalid review.');
        }
        $comment = array_key_exists('comment', $input) ? self::comment($input['comment']) : null;
        if ($input['decision'] === 'overridden' && $comment === null) {
            throw new InvalidArgumentException('Overriding a correction needs a comment.');
        }
        if (!self::uuids($familyId, $studentId, $exerciseId)) {
            return null;
        }

        return $this->repository->saveReview($actorId, strtolower($familyId), strtolower($studentId),
            strtolower($exerciseId), $input['decision'], $comment);
    }

    /** Same rules as the SPEC-027 note: 1–500 characters, line breaks allowed, no other control characters. */
    private static function comment(mixed $value): string
    {
        $comment = is_string($value) && mb_check_encoding($value, 'UTF-8') ? trim($value) : '';
        if ($comment === '' || mb_strlen($comment, 'UTF-8') > self::MAX_COMMENT
            || preg_match('/[\x00-\x09\x0B-\x1F\x7F]/', $comment) === 1) {
            throw new InvalidArgumentException('Invalid review comment.');
        }

        return $comment;
    }

    private static function uuids(string ...$ids): bool
    {
        foreach ($ids as $id) {
            if (preg_match(self::UUID, strtolower($id)) !== 1) {
                return false;
            }
        }

        return true;
    }
}
