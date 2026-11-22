<?php

declare(strict_types=1);

namespace AcademIA\Identity;

interface InitialGuardianRepository
{
    /** @throws \DomainException when the system was already initialized. */
    public function createFirstGuardian(string $email, string $passwordHash, string $familyAlias): string;
}
