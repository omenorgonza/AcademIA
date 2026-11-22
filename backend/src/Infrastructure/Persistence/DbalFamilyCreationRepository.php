<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Access\FamilyCreationRepository;
use Doctrine\DBAL\Connection;

final readonly class DbalFamilyCreationRepository implements FamilyCreationRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function actorIsGuardian(string $actorId): bool
    {
        return $this->connection->fetchOne(
            'SELECT 1 FROM family_membership m
             INNER JOIN app_user u ON u.id = m.user_id
             WHERE m.user_id = :actor AND m.role = :role
               AND m.is_active = TRUE AND u.is_active = TRUE LIMIT 1',
            ['actor' => $actorId, 'role' => 'guardian'],
        ) !== false;
    }

    public function createWithGuardian(string $actorId, string $alias): string
    {
        return $this->connection->transactional(function (Connection $connection) use ($actorId, $alias): string {
            // Authorisation is rechecked inside the transaction; the browser never assigns a role.
            if ($connection->fetchOne(
                'SELECT 1 FROM family_membership m
                 INNER JOIN app_user u ON u.id = m.user_id
                 WHERE m.user_id = :actor AND m.role = :role
                   AND m.is_active = TRUE AND u.is_active = TRUE LIMIT 1',
                ['actor' => $actorId, 'role' => 'guardian'],
            ) === false) {
                throw new \DomainException('Guardian membership no longer active.');
            }

            $random = random_bytes(16);
            $random[6] = chr((ord($random[6]) & 0x0f) | 0x40);
            $random[8] = chr((ord($random[8]) & 0x3f) | 0x80);
            $hex = bin2hex($random);
            $familyId = sprintf('%s-%s-%s-%s-%s',
                substr($hex, 0, 8), substr($hex, 8, 4), substr($hex, 12, 4),
                substr($hex, 16, 4), substr($hex, 20, 12));

            $connection->insert('family', ['id' => $familyId, 'display_name' => $alias]);
            $connection->insert('family_membership', [
                'family_id' => $familyId,
                'user_id' => $actorId,
                'role' => 'guardian',
            ]);

            return $familyId;
        });
    }
}
