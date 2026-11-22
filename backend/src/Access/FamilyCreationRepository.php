<?php

declare(strict_types=1);

namespace AcademIA\Access;

interface FamilyCreationRepository
{
    public function actorIsGuardian(string $actorId): bool;

    /** Persists both records in one transaction; returns the new UUID. */
    public function createWithGuardian(string $actorId, string $alias): string;
}
