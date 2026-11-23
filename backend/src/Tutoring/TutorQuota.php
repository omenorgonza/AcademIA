<?php

declare(strict_types=1);

namespace AcademIA\Tutoring;

interface TutorQuota
{
    /**
     * Atomically reserves one daily request, only for a currently active guardian.
     * Returns false when over quota OR access has been revoked.
     */
    public function consume(string $actorId, string $familyId): bool;
}
