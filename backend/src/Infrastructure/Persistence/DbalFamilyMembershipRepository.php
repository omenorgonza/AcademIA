<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Access\FamilyMembership;
use AcademIA\Access\FamilyMembershipRepository;
use AcademIA\Access\FamilyRole;
use Doctrine\DBAL\Connection;

final readonly class DbalFamilyMembershipRepository implements FamilyMembershipRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function findActive(string $actorId, string $familyId): ?FamilyMembership
    {
        $row = $this->connection->fetchAssociative(
            'SELECT family_id, user_id, role, student_id FROM family_membership
             WHERE family_id = :family AND user_id = :actor AND is_active = TRUE',
            ['family' => $familyId, 'actor' => $actorId],
        );

        if ($row === false) {
            return null;
        }

        return new FamilyMembership(
            $row['family_id'],
            $row['user_id'],
            FamilyRole::from($row['role']),
            true,
            $row['student_id'],
        );
    }
}
