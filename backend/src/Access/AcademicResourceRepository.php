<?php

declare(strict_types=1);

namespace AcademIA\Access;

interface AcademicResourceRepository
{
    public function findInFamily(string $familyId, string $resourceId): ?AcademicResource;
}
