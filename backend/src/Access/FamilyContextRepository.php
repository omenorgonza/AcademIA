<?php

declare(strict_types=1);

namespace AcademIA\Access;

interface FamilyContextRepository
{
    /** @return list<FamilyContext> */
    public function findActiveForActor(string $actorId): array;
}
