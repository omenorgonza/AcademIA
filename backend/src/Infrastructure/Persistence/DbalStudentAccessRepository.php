<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Access\StudentAccessRepository;
use AcademIA\Access\StudentAccessService;
use Doctrine\DBAL\Connection;

final readonly class DbalStudentAccessRepository implements StudentAccessRepository
{
    public function __construct(private Connection $db)
    {
    }

    public function issueCode(string $guardianId, string $familyId, string $studentId, string $codeHash): ?bool
    {
        return $this->db->transactional(function (Connection $db) use ($guardianId, $familyId, $studentId, $codeHash): ?bool {
            if (!$this->lockedGuardianOfDemo($db, $guardianId, $familyId, $studentId)) {
                return null;
            }

            // Only one pending code per student; a new one invalidates the previous.
            $db->executeStatement(
                'DELETE FROM student_access_code WHERE family_id = :family AND student_id = :student AND used_at IS NULL',
                ['family' => $familyId, 'student' => $studentId],
            );
            $db->executeStatement(
                sprintf(
                    "INSERT INTO student_access_code (token_hash, family_id, student_id, issued_by, expires_at)
                     VALUES (:hash, :family, :student, :guardian, NOW() + INTERVAL '%d minutes')",
                    StudentAccessService::CODE_TTL_MINUTES,
                ),
                ['hash' => $codeHash, 'family' => $familyId, 'student' => $studentId, 'guardian' => $guardianId],
            );

            return true;
        });
    }

    public function revoke(string $guardianId, string $familyId, string $studentId): ?bool
    {
        return $this->db->transactional(function (Connection $db) use ($guardianId, $familyId, $studentId): ?bool {
            if (!$this->lockedGuardianOfDemo($db, $guardianId, $familyId, $studentId)) {
                return null;
            }

            $db->executeStatement(
                'DELETE FROM student_access_code WHERE family_id = :family AND student_id = :student',
                ['family' => $familyId, 'student' => $studentId],
            );
            $this->dropAccount($db, $familyId, $studentId);

            return true;
        });
    }

    public function redeem(string $codeHash): ?string
    {
        return $this->db->transactional(function (Connection $db) use ($codeHash): ?string {
            $familyId = $db->fetchOne(
                'SELECT family_id FROM student_access_code WHERE token_hash = :hash',
                ['hash' => $codeHash],
            );
            if ($familyId === false
                || $db->fetchOne('SELECT id FROM family WHERE id = :id FOR UPDATE', ['id' => $familyId]) === false) {
                return null;
            }

            // Lock the code row; a concurrent redemption re-checks used_at and fails.
            $code = $db->fetchAssociative(
                "SELECT c.family_id, c.student_id FROM student_access_code c
                 JOIN demo_student_registration d ON d.student_id = c.student_id AND d.family_id = c.family_id
                 JOIN family_membership m ON m.family_id = c.family_id AND m.user_id = c.issued_by
                      AND m.role = 'guardian' AND m.is_active = TRUE
                 JOIN app_user g ON g.id = c.issued_by AND g.is_active = TRUE
                 WHERE c.token_hash = :hash AND c.used_at IS NULL AND c.expires_at > NOW()
                 FOR UPDATE OF c",
                ['hash' => $codeHash],
            );
            if ($code === false) {
                return null;
            }

            $family = (string) $code['family_id'];
            $student = (string) $code['student_id'];
            $db->executeStatement(
                'UPDATE student_access_code SET used_at = NOW() WHERE token_hash = :hash',
                ['hash' => $codeHash],
            );
            // Rotate: any previous student session belongs to a deleted account and stops working.
            $this->dropAccount($db, $family, $student);

            $userId = self::uuid();
            $db->insert('app_user', [
                'id' => $userId,
                'email' => $userId . '@' . StudentAccessService::ACCOUNT_DOMAIN,
                'password_hash' => '!code-only-account-' . bin2hex(random_bytes(16)),
            ]);
            $db->update('student_profile', ['user_id' => $userId], ['id' => $student, 'family_id' => $family]);
            $db->insert('family_membership', [
                'family_id' => $family, 'user_id' => $userId, 'role' => 'student', 'student_id' => $student,
            ]);
            $db->insert('student_access_account', [
                'user_id' => $userId, 'family_id' => $family, 'student_id' => $student,
            ]);

            return $userId;
        });
    }

    private function lockedGuardianOfDemo(Connection $db, string $guardianId, string $familyId, string $studentId): bool
    {
        if ($db->fetchOne('SELECT id FROM family WHERE id = :id FOR UPDATE', ['id' => $familyId]) === false) {
            return false;
        }

        return $db->fetchOne(
            "SELECT 1 FROM family_membership m
             JOIN app_user u ON u.id = m.user_id AND u.is_active = TRUE
             JOIN demo_student_registration d ON d.family_id = m.family_id AND d.student_id = :student
             WHERE m.family_id = :family AND m.user_id = :guardian AND m.role = 'guardian' AND m.is_active = TRUE",
            ['family' => $familyId, 'guardian' => $guardianId, 'student' => $studentId],
        ) !== false;
    }

    private function dropAccount(Connection $db, string $familyId, string $studentId): void
    {
        $userId = $db->fetchOne(
            'SELECT user_id FROM student_access_account WHERE family_id = :family AND student_id = :student',
            ['family' => $familyId, 'student' => $studentId],
        );
        if ($userId === false) {
            return;
        }

        // Membership first: it references (family, student, user) on student_profile.
        $db->executeStatement(
            'DELETE FROM family_membership WHERE family_id = :family AND user_id = :user',
            ['family' => $familyId, 'user' => $userId],
        );
        $db->executeStatement(
            'UPDATE student_profile SET user_id = NULL WHERE family_id = :family AND id = :student AND user_id = :user',
            ['family' => $familyId, 'student' => $studentId, 'user' => $userId],
        );
        $db->executeStatement('DELETE FROM app_user WHERE id = :user', ['user' => $userId]);
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = bin2hex($bytes);

        return sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4),
            substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20, 12));
    }
}
