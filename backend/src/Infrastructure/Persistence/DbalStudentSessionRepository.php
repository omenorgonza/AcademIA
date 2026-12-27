<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Access\StudentSessionRepository;
use Doctrine\DBAL\Connection;

final readonly class DbalStudentSessionRepository implements StudentSessionRepository
{
    // Active code account + active student membership + still-registered demo profile.
    private const CONTEXT = "SELECT a.family_id, a.student_id, s.display_name FROM student_access_account a
        JOIN app_user u ON u.id = a.user_id AND u.is_active = TRUE
        JOIN family_membership m ON m.family_id = a.family_id AND m.user_id = a.user_id
             AND m.role = 'student' AND m.student_id = a.student_id AND m.is_active = TRUE
        JOIN student_profile s ON s.id = a.student_id AND s.family_id = a.family_id AND s.user_id = a.user_id
        JOIN demo_student_registration d ON d.student_id = a.student_id AND d.family_id = a.family_id
        WHERE a.user_id = :user";

    public function __construct(private Connection $db)
    {
    }

    public function contextFor(string $userId): ?array
    {
        $row = $this->db->fetchAssociative(self::CONTEXT, ['user' => $userId]);

        return $row === false ? null : [
            'familyId' => (string) $row['family_id'],
            'studentId' => (string) $row['student_id'],
            'alias' => (string) $row['display_name'],
        ];
    }

    public function listActivities(string $userId): ?array
    {
        $context = $this->contextFor($userId);
        if ($context === null) {
            return null;
        }

        return $this->db->fetchAllAssociative(
            'SELECT a.id, a.subject_id AS "subjectId", a.student_id AS "studentId",
                    a.kind, a.title, a.due_date::text AS "dueDate", a.status
             FROM study_activity a WHERE a.family_id = :family AND a.student_id = :student
             ORDER BY a.due_date, a.id',
            ['family' => $context['familyId'], 'student' => $context['studentId']],
        );
    }

    public function changeAssignmentStatus(string $userId, string $activityId, string $status): ?bool
    {
        return $this->db->transactional(function (Connection $db) use ($userId, $activityId, $status): ?bool {
            // Same lock order as guardian mutations and revocation: family row first.
            $familyId = $db->fetchOne('SELECT family_id FROM student_access_account WHERE user_id = :user', ['user' => $userId]);
            if ($familyId === false
                || $db->fetchOne('SELECT id FROM family WHERE id = :id FOR UPDATE', ['id' => $familyId]) === false) {
                return null;
            }
            $context = $db->fetchAssociative(self::CONTEXT, ['user' => $userId]);
            if ($context === false) {
                return null;
            }

            $updated = $db->executeStatement(
                "UPDATE study_activity SET status = :status,
                    completed_at = CASE WHEN :statusForTimestamp = 'completed'
                        THEN COALESCE(completed_at, NOW()) ELSE NULL END
                 WHERE id = :id AND family_id = :family AND student_id = :student AND kind = 'assignment'",
                [
                    'status' => $status, 'statusForTimestamp' => $status, 'id' => $activityId,
                    'family' => $context['family_id'], 'student' => $context['student_id'],
                ],
            );

            return $updated === 1 ? true : null;
        });
    }
}
