<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Security;

use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/** Login identity only; family permissions must still be checked through the Access domain. */
final readonly class DatabaseUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    public function __construct(
        private string $id,
        private string $email,
        private string $passwordHash,
        private bool $studentAccess = false,
    ) {
    }

    public function getUserIdentifier(): string
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getRoles(): array
    {
        // Authentication alone grants no family permissions; ROLE_STUDENT only narrows the session.
        return $this->studentAccess ? ['ROLE_USER', 'ROLE_STUDENT'] : ['ROLE_USER'];
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function eraseCredentials(): void
    {
    }
}
