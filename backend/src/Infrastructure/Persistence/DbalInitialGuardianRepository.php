<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Identity\InitialGuardianRepository;
use Doctrine\DBAL\Connection;
use DomainException;

final readonly class DbalInitialGuardianRepository implements InitialGuardianRepository
{
    public function __construct(private Connection $connection)
    {
    }

    public function createFirstGuardian(string $email, string $passwordHash, string $familyAlias): string
    {
        return $this->connection->transactional(function (Connection $db) use (
            $email,
            $passwordHash,
            $familyAlias,
        ): string {
            // Serialize bootstrap attempts, including attempts from different processes.
            $db->executeStatement('SELECT pg_advisory_xact_lock(15015)');

            // A revoked or inactive guardian still counts: no untrusted "takeover" bootstrap.
            if ((int) $db->fetchOne("SELECT count(*) FROM family_membership WHERE role = 'guardian'") !== 0) {
                throw new DomainException('Initial guardian has already been provisioned.');
            }

            $newId = static function (): string {
                $bytes = random_bytes(16);
                $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
                $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
                $hex = bin2hex($bytes);

                return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' .
                    substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
            };

            $userId = $newId();
            $familyId = $newId();

            $db->insert('app_user', [
                'id' => $userId,
                'email' => $email,
                'password_hash' => $passwordHash,
            ]);
            $db->insert('family', [
                'id' => $familyId,
                'display_name' => $familyAlias,
            ]);
            $db->insert('family_membership', [
                'family_id' => $familyId,
                'user_id' => $userId,
                'role' => 'guardian',
            ]);

            return $familyId;
        });
    }
}
