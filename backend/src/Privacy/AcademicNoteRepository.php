<?php

declare(strict_types=1);

namespace AcademIA\Privacy;

/**
 * Internal-only port. No route or service exposes academic notes yet.
 * NULL is returned for both forbidden and unknown resources.
 */
interface AcademicNoteRepository
{
    public function save(string $actorId, string $familyId, string $activityId, string $note): bool;

    public function read(string $actorId, string $familyId, string $activityId): ?string;
}
