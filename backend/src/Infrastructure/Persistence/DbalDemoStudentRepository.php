<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Access\DemoStudentRepository;
use Doctrine\DBAL\Connection;

final readonly class DbalDemoStudentRepository implements DemoStudentRepository
{
    public function __construct(private Connection $connection)
    {
    }

    private function isGuardian(Connection $db, string $actorId, string $familyId): bool
    {
        return $db->fetchOne(
            "SELECT 1 FROM family_membership m JOIN app_user u ON u.id = m.user_id
             WHERE m.family_id = :family AND m.user_id = :actor
               AND m.role = 'guardian' AND m.is_active = TRUE AND u.is_active = TRUE",
            ['family' => $familyId, 'actor' => $actorId],
        ) !== false;
    }

    public function listForGuardian(string $actorId, string $familyId): ?array
    {
        if (!$this->isGuardian($this->connection, $actorId, $familyId)) {
            return null;
        }

        $rows = $this->connection->fetchAllAssociative(
            'SELECT s.id, s.display_name FROM demo_student_registration d
             JOIN student_profile s ON s.id = d.student_id AND s.family_id = d.family_id
             WHERE d.family_id = :family ORDER BY d.confirmed_at, s.id',
            ['family' => $familyId],
        );

        return array_map(static fn (array $row): array => [
            'studentId' => (string) $row['id'],
            'alias' => (string) $row['display_name'],
        ], $rows);
    }

    public function createForGuardian(string $actorId, string $familyId, string $alias): ?string
    {
        return $this->connection->transactional(function (Connection $db) use ($actorId, $familyId, $alias): ?string {
            // Lock the family row and check active guardianship in the same transaction.
            if ($db->fetchOne('SELECT id FROM family WHERE id = :id FOR UPDATE', ['id' => $familyId]) === false
                || !$this->isGuardian($db, $actorId, $familyId)) {
                return null;
            }

            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
            $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
            $hex = bin2hex($bytes);
            $id = sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4),
                substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));

            $db->insert('student_profile', [
                'id' => $id, 'family_id' => $familyId, 'display_name' => $alias,
            ]);
            $db->insert('demo_student_registration', [
                'student_id' => $id, 'family_id' => $familyId, 'guardian_id' => $actorId,
            ]);

            return $id;
        });
    }

    public function removeForGuardian(string $actorId, string $familyId, string $studentId): ?bool
    {
        return $this->connection->transactional(function (Connection $db) use ($actorId, $familyId, $studentId): ?bool {
            if ($db->fetchOne('SELECT id FROM family WHERE id = :id FOR UPDATE', ['id' => $familyId]) === false
                || !$this->isGuardian($db, $actorId, $familyId)) {
                return null;
            }

            if ($db->fetchOne(
                'SELECT 1 FROM demo_student_registration WHERE student_id = :student AND family_id = :family',
                ['student' => $studentId, 'family' => $familyId],
            ) === false) {
                return null;
            }

            // If any material or account is attached, never perform an unsafe destructive deletion.
            if ($db->fetchOne(
                'SELECT 1 FROM academic_resource WHERE family_id = :family AND student_id = :student LIMIT 1',
                ['family' => $familyId, 'student' => $studentId],
            ) !== false || $db->fetchOne(
                'SELECT 1 FROM family_membership WHERE family_id = :family AND student_id = :student LIMIT 1',
                ['family' => $familyId, 'student' => $studentId],
            ) !== false) {
                return false;
            }

            $deleted = $db->executeStatement(
                'DELETE FROM student_profile WHERE id = :student AND family_id = :family',
                ['student' => $studentId, 'family' => $familyId],
            );

            return $deleted === 1;
        });
    }
}
