<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Security;

use Doctrine\DBAL\Connection;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\Exception\UserNotFoundException;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Core\User\UserProviderInterface;

/** Verifies active identity on both initial login and session refresh. */
final readonly class DbalUserProvider implements UserProviderInterface
{
    public function __construct(private Connection $connection)
    {
    }

    public function loadUserByIdentifier(string $identifier): UserInterface
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, email, password_hash FROM app_user
             WHERE (lower(email) = :email OR id::text = :id) AND is_active = TRUE
             LIMIT 1',
            ['email' => strtolower(trim($identifier)), 'id' => $identifier],
        );

        if ($row === false) {
            throw new UserNotFoundException();
        }

        return new DatabaseUser(
            (string) $row['id'],
            (string) $row['email'],
            (string) $row['password_hash'],
        );
    }

    public function refreshUser(UserInterface $user): UserInterface
    {
        if (!$user instanceof DatabaseUser) {
            throw new UnsupportedUserException();
        }

        return $this->loadUserByIdentifier($user->getUserIdentifier());
    }

    public function supportsClass(string $class): bool
    {
        return is_a($class, DatabaseUser::class, true);
    }
}
