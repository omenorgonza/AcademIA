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
            'SELECT m.family_id, m.user_id, m.role, m.student_id
             FROM family_membership m
             INNER JOIN app_user u ON u.id = m.user_id
             WHERE m.family_id = :family AND m.user_id = :actor
               AND m.is_active = TRUE AND u.is_active = TRUE',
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
