<?php

declare(strict_types=1);

namespace AcademIA\Progress;

/** Family and student always come from the account or a verified guardian membership. NULL: forbidden. */
interface ProgressRepository
{
    public const MAX_REVIEWS = 20;

    /** @return array{exercises:list<array<string,mixed>>,activities:list<array<string,mixed>>}|null */
    public function studentFacts(string $studentUserId): ?array;

    /** @return array{exercises:list<array<string,mixed>>,activities:list<array<string,mixed>>}|null */
    public function guardianFacts(string $actorId, string $familyId, string $studentId): ?array;

    /**
     * Appends a review of an answered exercise; the comment is encrypted at rest.
     * @return string|null new review id; null when not accessible or not answered
     * @throws ReviewLimitReached
     */
    public function saveReview(
        string $actorId, string $familyId, string $studentId, string $exerciseId, string $decision, ?string $comment,
    ): ?string;
}
