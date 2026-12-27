<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Privacy\AcademicFieldCipher;
use AcademIA\Privacy\StudentDataRepository;
use Doctrine\DBAL\Connection;

/** SPEC-032: every query is bound to (family, student) after the guardian check; nothing else leaks in. */
final readonly class DbalStudentDataRepository implements StudentDataRepository
{
    public const FORMAT = 'academia-student-export/1';
    private const TS = 'to_char(%s AT TIME ZONE \'UTC\', \'YYYY-MM-DD"T"HH24:MI:SS"Z"\')';

    public function __construct(private Connection $db, private AcademicFieldCipher $cipher)
    {
    }

    public function exportForGuardian(string $actorId, string $familyId, string $studentId): ?array
    {
        $key = ['family' => $familyId, 'student' => $studentId];
        if ($this->db->fetchOne(DbalExerciseRepository::GUARDIAN, $key + ['actor' => $actorId]) === false) {
            return null;
        }
        $profile = $this->db->fetchAssociative('SELECT s.id, s.display_name, ' . self::ts('d.confirmed_at') . ' AS registered_at
            FROM student_profile s JOIN demo_student_registration d ON d.family_id = s.family_id AND d.student_id = s.id
            WHERE s.family_id = :family AND s.id = :student', $key);
        if ($profile === false) {
            return null;
        }
        $rows = fn (string $sql): array => $this->db->fetchAllAssociative($sql, $key);
        $decrypt = fn (?string $text, string $field): ?string => $text === null ? null
            : $this->cipher->decrypt($text, $familyId, $studentId, $field);
        $account = $this->db->fetchOne('SELECT ' . self::ts('created_at')
            . ' FROM student_access_account WHERE family_id = :family AND student_id = :student', $key);

        return [
            'format' => self::FORMAT,
            'generatedAt' => gmdate('Y-m-d\TH:i:s\Z'),
            'familyId' => $familyId,
            'student' => ['id' => (string) $profile['id'], 'alias' => (string) $profile['display_name'],
                'registeredAt' => (string) $profile['registered_at']],
            'studentAccess' => [
                'accountCreatedAt' => is_string($account) ? $account : null,
                // Only dates: code hashes and the issuing account are credentials, not student data.
                'codes' => $rows('SELECT ' . self::ts('created_at') . ' AS "createdAt", ' . self::ts('expires_at')
                    . ' AS "expiresAt", ' . self::ts('used_at') . ' AS "usedAt" FROM student_access_code
                    WHERE family_id = :family AND student_id = :student ORDER BY created_at'),
            ],
            'enrollments' => $rows('SELECT e.subject_id AS "subjectId", s.name AS "subjectName", c.name AS "courseName"
                FROM study_enrollment e
                JOIN study_subject s ON s.family_id = e.family_id AND s.id = e.subject_id
                JOIN study_course c ON c.family_id = s.family_id AND c.id = s.course_id
                WHERE e.family_id = :family AND e.student_id = :student ORDER BY c.name, s.name, e.subject_id'),
            'activities' => array_map(static fn (array $row): array => array_diff_key($row, ['ciphertext' => true])
                + ['note' => $decrypt($row['ciphertext'], 'private_note')], $rows(
                'SELECT a.id, s.name AS "subjectName", t.name AS "topicName", a.kind, a.title,
                        a.due_date::text AS "dueDate", a.status, ' . self::ts('a.created_at') . ' AS "createdAt", '
                . self::ts('a.completed_at') . ' AS "completedAt", n.ciphertext
                 FROM study_activity a
                 JOIN study_subject s ON s.family_id = a.family_id AND s.id = a.subject_id
                 LEFT JOIN study_topic t ON t.family_id = a.family_id AND t.id = a.topic_id
                 LEFT JOIN study_private_note n ON n.family_id = a.family_id AND n.activity_id = a.id
                      AND n.student_id = a.student_id
                 WHERE a.family_id = :family AND a.student_id = :student ORDER BY a.due_date, a.id')),
            'exercises' => $this->exercises($rows, $decrypt),
            'exerciseUsage' => array_map(static fn (array $row): array => ['date' => (string) $row['usage_date'],
                'count' => (int) $row['request_count']], $rows('SELECT usage_date::text AS usage_date, request_count
                FROM tutor_exercise_usage WHERE family_id = :family AND student_id = :student ORDER BY usage_date')),
            'academicResources' => $rows('SELECT id, kind, ' . self::ts('created_at') . ' AS "createdAt"
                FROM academic_resource WHERE family_id = :family AND student_id = :student ORDER BY created_at, id'),
            // Guardian accounts are named; code-only student accounts carry no meaningful address.
            'accessLog' => $rows("SELECT l.resource, l.actor_role AS \"actorRole\",
                    CASE WHEN l.actor_role = 'guardian' THEN u.email END AS actor, "
                . self::ts('l.accessed_at') . ' AS "accessedAt"
                FROM academic_access_log l LEFT JOIN app_user u ON u.id = l.actor_id
                WHERE l.family_id = :family AND l.student_id = :student ORDER BY l.accessed_at, l.id'),
        ];
    }

    public function eraseForGuardian(string $actorId, string $familyId, string $studentId, string $alias): ?bool
    {
        return $this->db->transactional(function (Connection $db) use ($actorId, $familyId, $studentId, $alias): ?bool {
            $key = ['family' => $familyId, 'student' => $studentId];
            // Same lock order as every family mutation: family row first, then re-check the guardian.
            if ($db->fetchOne('SELECT id FROM family WHERE id = :id FOR UPDATE', ['id' => $familyId]) === false
                || $db->fetchOne(DbalExerciseRepository::GUARDIAN, $key + ['actor' => $actorId]) === false) {
                return null;
            }
            $stored = $db->fetchOne('SELECT display_name FROM student_profile WHERE family_id = :family AND id = :student', $key);
            if (!is_string($stored)) {
                return null;
            }
            if (!hash_equals($stored, $alias)) {
                return false;
            }

            // Code-only accounts exist only for this student; memberships first (they reference the profile).
            $accounts = $db->fetchFirstColumn(
                'SELECT user_id FROM student_access_account WHERE family_id = :family AND student_id = :student', $key);
            $db->executeStatement('DELETE FROM family_membership WHERE family_id = :family AND student_id = :student', $key);
            $db->executeStatement('UPDATE student_profile SET user_id = NULL WHERE family_id = :family AND id = :student', $key);
            foreach ($accounts as $account) {
                $db->executeStatement('DELETE FROM app_user WHERE id = :user', ['user' => $account]);
            }
            $db->executeStatement('DELETE FROM academic_resource WHERE family_id = :family AND student_id = :student', $key);
            // Cascades: registration, enrollments, activities, notes, exercises, reviews, usage, codes, access log.
            $db->executeStatement('DELETE FROM student_profile WHERE family_id = :family AND id = :student', $key);
            // The family keeps evidence of the erasure, without any reference to the erased student.
            $db->executeStatement("INSERT INTO academic_access_log (family_id, actor_id, actor_role, resource)
                VALUES (:family, :actor, 'guardian', 'erasure')", ['family' => $familyId, 'actor' => $actorId]);

            return true;
        });
    }

    /**
     * @param \Closure(string):list<array<string,mixed>> $rows
     * @param \Closure(?string,string):?string $decrypt
     * @return list<array<string,mixed>>
     */
    private function exercises(\Closure $rows, \Closure $decrypt): array
    {
        $reviews = [];
        foreach ($rows('SELECT r.exercise_id, r.decision, r.comment_ciphertext, u.email, ' . self::ts('r.created_at')
            . ' AS reviewed_at FROM study_exercise_review r LEFT JOIN app_user u ON u.id = r.reviewer_id
            WHERE r.family_id = :family AND r.student_id = :student ORDER BY r.created_at, r.id') as $row) {
            $reviews[(string) $row['exercise_id']][] = [
                'decision' => (string) $row['decision'],
                'comment' => $decrypt($row['comment_ciphertext'], 'exercise_review'),
                'reviewedAt' => (string) $row['reviewed_at'],
                'reviewer' => is_string($row['email']) ? $row['email'] : null,
            ];
        }

        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'], 'subjectName' => (string) $row['subject_name'],
            'topicName' => (string) $row['topic_name'], 'prompt' => (string) $row['prompt'],
            'hint' => (string) $row['hint'], 'model' => (string) $row['model'],
            'createdAt' => (string) $row['created_at'],
            'answeredAt' => is_string($row['answered_at']) ? $row['answered_at'] : null,
            'answer' => $decrypt($row['answer_ciphertext'], 'exercise_answer'),
            'feedback' => is_string($row['feedback_ciphertext'])
                ? json_decode((string) $decrypt($row['feedback_ciphertext'], 'exercise_feedback'), true, 8, JSON_THROW_ON_ERROR)
                : null,
            'reviews' => $reviews[(string) $row['id']] ?? [],
        ], $rows('SELECT x.id, s.name AS subject_name, tp.name AS topic_name, x.prompt, x.hint, x.model,
                x.answer_ciphertext, x.feedback_ciphertext, ' . self::ts('x.created_at') . ' AS created_at, '
            . self::ts('x.answered_at') . ' AS answered_at
            FROM study_exercise x
            JOIN study_topic tp ON tp.family_id = x.family_id AND tp.id = x.topic_id
            JOIN study_subject s ON s.family_id = x.family_id AND s.id = x.subject_id
            WHERE x.family_id = :family AND x.student_id = :student ORDER BY x.created_at, x.id'));
    }

    private static function ts(string $column): string
    {
        return sprintf(self::TS, $column);
    }
}
