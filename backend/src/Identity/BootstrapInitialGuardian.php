<?php

declare(strict_types=1);

namespace AcademIA\Identity;

use InvalidArgumentException;

final readonly class BootstrapInitialGuardian
{
    public function __construct(
        private InitialGuardianRepository $repository,
        private CredentialHasher $hasher,
    ) {
    }

    public function create(string $email, string $plainPassword, string $familyAlias): string
    {
        $email = strtolower(trim($email));
        $familyAlias = trim($familyAlias);

        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('Invalid adult email.');
        }

        if (strlen($familyAlias) < 1 || strlen($familyAlias) > 80
            || preg_match('/^[A-Za-z0-9 _-]+$/D', $familyAlias) !== 1) {
            throw new InvalidArgumentException('Invalid family alias.');
        }

        // The credential adapter validates password length; never log it.
        $passwordHash = $this->hasher->hash($plainPassword);

        return $this->repository->createFirstGuardian($email, $passwordHash, $familyAlias);
    }
}
