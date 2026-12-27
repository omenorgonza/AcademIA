<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Privacy\AcademicFieldCipher;
use AcademIA\Privacy\AcademicNoteRepository;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

/**
 * Encrypted guardian note store for synthetic activities (SPEC-023-B, exposed by SPEC-027).
 * Permission checks happen before encryption/decryption. Only ciphertext is persisted.
 * No student access and no real-minor data allowed.
 */
final readonly class DbalAcademicNoteRepository implements AcademicNoteRepository
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/iD';

    public function __construct(private Connection $db, private AcademicFieldCipher $cipher)
    {
    }

    public function save(string $actorId, string $familyId, string $activityId, string $note): bool
    {
        self::validateIds($actorId, $familyId, $activityId);
        if (strlen($note) < 1 || strlen($note) > 4096 || !mb_check_encoding($note, 'UTF-8')) {
            throw new InvalidArgumentException('Invalid academic note.');
        }

        return $this->db->transactional(function (Connection $db) use ($actorId, $familyId, $activityId, $note): bool {
            // Serialize writes and revocation against family-scoped activity changes.
            if ($db->fetchOne('SELECT id FROM family WHERE id = :family FOR UPDATE', ['family' => $familyId]) === false) {
                return false;
            }
            $studentId = $this->authorizedStudent($actorId, $familyId, $activityId);
            if ($studentId === null) {
                return false;
            }
            $encrypted = $this->cipher->encrypt($note, $familyId, $studentId, 'private_note');
            $db->executeStatement(
                'INSERT INTO study_private_note (family_id, activity_id, student_id, ciphertext)
                 VALUES (:family, :activity, :student, :ciphertext)
                 ON CONFLICT (family_id, activity_id) DO UPDATE
                   SET ciphertext = EXCLUDED.ciphertext, updated_at = NOW()',
                [
                    'family' => $familyId, 'activity' => $activityId,
                    'student' => $studentId, 'ciphertext' => $encrypted,
                ],
            );
            return true;
        });
    }

    public function read(string $actorId, string $familyId, string $activityId): ?string
    {
        self::validateIds($actorId, $familyId, $activityId);
        // All readers must be active guardian members with an explicitly synthetic student.
        $studentId = $this->authorizedStudent($actorId, $familyId, $activityId);
        if ($studentId === null) {
            return null;
        }
        $encrypted = $this->db->fetchOne(
            'SELECT ciphertext FROM study_private_note
             WHERE family_id = :family AND activity_id = :activity AND student_id = :student',
            ['family' => $familyId, 'activity' => $activityId, 'student' => $studentId],
        );
        if (!is_string($encrypted)) {
            return null;
        }

        return $this->cipher->decrypt($encrypted, $familyId, $studentId, 'private_note');
    }

    private function authorizedStudent(string $actorId, string $familyId, string $activityId): ?string
    {
        $student = $this->db->fetchOne(
            "SELECT a.student_id FROM study_activity a
               JOIN demo_student_registration d ON d.family_id = a.family_id
                    AND d.student_id = a.student_id
               JOIN family_membership m ON m.family_id = a.family_id
                    AND m.user_id = :actor AND m.role = 'guardian' AND m.is_active = TRUE
               JOIN app_user u ON u.id = m.user_id AND u.is_active = TRUE
             WHERE a.family_id = :family AND a.id = :activity",
            ['actor' => $actorId, 'family' => $familyId, 'activity' => $activityId],
        );

        return is_string($student) ? $student : null;
    }

    private static function validateIds(string ...$ids): void
    {
        foreach ($ids as $id) {
            if (preg_match(self::UUID, $id) !== 1) {
                throw new InvalidArgumentException('Invalid academic note identifier.');
            }
        }
    }
}
