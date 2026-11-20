<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Identity\AccountRepository;
use AcademIA\Identity\StoredAccount;
use Doctrine\DBAL\Connection;

final readonly class DbalAccountRepository implements AccountRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function findByEmail(string $normalizedEmail): ?StoredAccount
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, password_hash, is_active
             FROM app_user
             WHERE lower(email) = :email',
            ['email' => $normalizedEmail],
        );

        if ($row === false) {
            return null;
        }

        return new StoredAccount(
            (string) $row['id'],
            (string) $row['password_hash'],
            filter_var($row['is_active'], FILTER_VALIDATE_BOOLEAN),
        );
    }
}
