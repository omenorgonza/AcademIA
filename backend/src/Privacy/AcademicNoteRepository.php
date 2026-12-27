<?php

declare(strict_types=1);

namespace AcademIA\Privacy;

/**
 * Guardian-only port, exposed by SPEC-027 through ActivityNoteService.
 * NULL is returned for both forbidden and unknown resources.
 */
interface AcademicNoteRepository
{
    public function save(string $actorId, string $familyId, string $activityId, string $note): bool;

    public function read(string $actorId, string $familyId, string $activityId): ?string;
}
