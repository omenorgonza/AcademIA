<?php

declare(strict_types=1);

namespace AcademIA\Access;

final readonly class FamilyContext
{
    public function __construct(
        public string $familyId,
        public FamilyRole $role,
    ) {
    }
}
