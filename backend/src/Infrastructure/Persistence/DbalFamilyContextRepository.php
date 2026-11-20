<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Access\FamilyContext;
use AcademIA\Access\FamilyContextRepository;
use AcademIA\Access\FamilyRole;
use Doctrine\DBAL\Connection;

final readonly class DbalFamilyContextRepository implements FamilyContextRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function findActiveForActor(string $actorId): array
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT m.family_id, m.role
             FROM family_membership m
             INNER JOIN app_user u ON u.id = m.user_id
             WHERE m.user_id = :actor AND m.is_active = TRUE AND u.is_active = TRUE
             ORDER BY m.family_id',
            ['actor' => $actorId],
        );

        return array_map(
            static fn (array $row): FamilyContext => new FamilyContext(
                (string) $row['family_id'],
                FamilyRole::from((string) $row['role']),
            ),
            $rows,
        );
    }
}
