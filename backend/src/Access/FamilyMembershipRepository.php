<?php

declare(strict_types=1);

namespace AcademIA\Access;

interface FamilyMembershipRepository
{
    public function findActive(string $actorId, string $familyId): ?FamilyMembership;
}
