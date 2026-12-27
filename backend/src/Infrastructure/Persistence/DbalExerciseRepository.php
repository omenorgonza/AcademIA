<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Exercises\ExerciseRepository;
use AcademIA\Privacy\AcademicFieldCipher;
use Doctrine\DBAL\Connection;

/** Family and student always come from the account or a verified guardian membership. */
final readonly class DbalExerciseRepository implements ExerciseRepository
{
    // Validated topic, active up to its course, in a subject the student is enrolled in.
    private const PRACTICE = 'FROM study_topic t
        JOIN study_subject s ON s.family_id = t.family_id AND s.id = t.subject_id AND s.archived_at IS NULL
        JOIN study_course c ON c.family_id = s.family_id AND c.id = s.course_id AND c.archived_at IS NULL
        JOIN study_enrollment e ON e.family_id = t.family_id AND e.subject_id = t.subject_id AND e.student_id = :student
        WHERE t.family_id = :family AND t.archived_at IS NULL AND t.validated_at IS NOT NULL';

    // Proposed under the topic's current validation (retire/rename/archive voids it). Reused by SPEC-030.
    public const CURRENT = 'EXISTS (SELECT 1 ' . self::PRACTICE . ' AND t.id = x.topic_id AND x.created_at >= t.validated_at)';

    // Active guardian of the family of a still-registered demo profile. Reused by SPEC-030.
    public const GUARDIAN = "SELECT 1 FROM family_membership m
           JOIN app_user u ON u.id = m.user_id AND u.is_active = TRUE
           JOIN demo_student_registration d ON d.family_id = m.family_id AND d.student_id = :student
         WHERE m.family_id = :family AND m.user_id = :actor AND m.role = 'guardian' AND m.is_active = TRUE";

    // Pending, own and still current.
    private const ANSWERABLE = 'x.family_id = :family AND x.student_id = :student AND x.id = :id AND x.answered_at IS NULL
        AND ' . self::CURRENT;

    public function __construct(private Connection $db, private AcademicFieldCipher $cipher)
    {
    }

    public function practiceTopics(string $studentUserId): ?array
    {
        $context = $this->context($this->db, $studentUserId);
        if ($context === null) {
            return null;
        }
        $rows = $this->db->fetchAllAssociative(
            'SELECT t.id, t.name, s.name AS subject_name ' . self::PRACTICE . ' ORDER BY s.name, t.name, t.id', $context,
        );

        return array_map(static fn (array $row): array => [
            'id' => (string) $row['id'], 'name' => (string) $row['name'], 'subjectName' => (string) $row['subject_name'],
        ], $rows);
    }

    public function practiceTopic(string $studentUserId, string $topicId): ?array
    {
        $context = $this->context($this->db, $studentUserId);
        $name = $context === null ? false
            : $this->db->fetchOne('SELECT t.name ' . self::PRACTICE . ' AND t.id = :topic', $context + ['topic' => $topicId]);

        return is_string($name) ? ['name' => $name] : null;
    }

    public function saveProposal(string $studentUserId, string $topicId, array $proposal): ?string
    {
        return $this->db->transactional(function (Connection $db) use ($studentUserId, $topicId, $proposal): ?string {
            $context = $this->lockedContext($db, $studentUserId);
            if ($context === null) {
                return null;
            }
            $id = self::uuid();
            $inserted = $db->executeStatement(
                'INSERT INTO study_exercise (id, family_id, subject_id, topic_id, student_id, prompt, hint, model)
                 SELECT CAST(:id AS uuid), t.family_id, t.subject_id, t.id, e.student_id,
                        CAST(:prompt AS varchar), CAST(:hint AS varchar), CAST(:model AS varchar) '
                . self::PRACTICE . ' AND t.id = :topic',
                $context + ['id' => $id, 'topic' => $topicId, 'prompt' => $proposal['prompt'],
                    'hint' => $proposal['hint'], 'model' => $proposal['model']],
            );

            return $inserted === 1 ? $id : null;
        });
    }

    public function pendingExercise(string $studentUserId, string $exerciseId): ?array
    {
        $context = $this->context($this->db, $studentUserId);
        $row = $context === null ? false : $this->db->fetchAssociative(
            'SELECT tp.name, x.prompt FROM study_exercise x
             JOIN study_topic tp ON tp.family_id = x.family_id AND tp.id = x.topic_id
             WHERE ' . self::ANSWERABLE,
            $context + ['id' => $exerciseId],
        );

        return $row === false ? null : ['topicName' => (string) $row['name'], 'prompt' => (string) $row['prompt']];
    }

    public function saveAnswer(string $studentUserId, string $exerciseId, string $answer, array $feedback): ?bool
    {
        return $this->db->transactional(function (Connection $db) use ($studentUserId, $exerciseId, $answer, $feedback): ?bool {
            $context = $this->lockedContext($db, $studentUserId);
            if ($context === null) {
                return null;
            }
            $stored = json_encode(['criteria' => $feedback['criteria'], 'nextStep' => $feedback['nextStep']],
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            // Only ciphertext bound to family, student and field is persisted.
            $updated = $db->executeStatement(
                'UPDATE study_exercise x SET answer_ciphertext = :answer, feedback_ciphertext = :feedback, answered_at = NOW()
                 WHERE ' . self::ANSWERABLE,
                $context + [
                    'id' => $exerciseId,
                    'answer' => $this->cipher->encrypt($answer, $context['family'], $context['student'], 'exercise_answer'),
                    'feedback' => $this->cipher->encrypt($stored, $context['family'], $context['student'], 'exercise_feedback'),
                ],
            );

            return $updated === 1 ? true : null;
        });
    }

    public function listForStudent(string $studentUserId): ?array
    {
        $context = $this->context($this->db, $studentUserId);

        return $context === null ? null : $this->exercises($context['family'], $context['student'], false);
    }

    public function listForGuardian(string $actorId, string $familyId, string $studentId): ?array
    {
        $allowed = $this->db->fetchOne(self::GUARDIAN, ['family' => $familyId, 'student' => $studentId, 'actor' => $actorId]);

        return $allowed === false ? null : $this->exercises($familyId, $studentId, true);
    }

    /** @return list<array<string,mixed>> newest first, decrypted only after authorization */
    private function exercises(string $familyId, string $studentId, bool $guardian): array
    {
        $reviews = $this->reviews($familyId, $studentId, $guardian);
        $rows = $this->db->fetchAllAssociative(
            'SELECT x.id, x.topic_id, tp.name AS topic_name, x.prompt, x.hint, x.model,
                    x.answer_ciphertext, x.feedback_ciphertext, (' . self::CURRENT . ')::int AS is_current
             FROM study_exercise x JOIN study_topic tp ON tp.family_id = x.family_id AND tp.id = x.topic_id
             WHERE x.family_id = :family AND x.student_id = :student
             ORDER BY x.created_at DESC, x.id LIMIT 50',
            ['family' => $familyId, 'student' => $studentId],
        );

        return array_map(function (array $row) use ($familyId, $studentId, $guardian, $reviews): array {
            $answered = is_string($row['answer_ciphertext']) && is_string($row['feedback_ciphertext']);
            $feedback = $answered ? json_decode(
                $this->cipher->decrypt($row['feedback_ciphertext'], $familyId, $studentId, 'exercise_feedback'),
                true, 8, JSON_THROW_ON_ERROR,
            ) : null;

            return [
                'id' => (string) $row['id'], 'topicId' => (string) $row['topic_id'],
                'topicName' => (string) $row['topic_name'], 'prompt' => (string) $row['prompt'],
                'hint' => (string) $row['hint'], 'model' => (string) $row['model'],
                // A pending exercise the topic no longer backs is voided and cannot be answered.
                'status' => $answered ? 'answered' : ((int) $row['is_current'] === 1 ? 'proposed' : 'voided'),
                'answer' => $answered
                    ? $this->cipher->decrypt($row['answer_ciphertext'], $familyId, $studentId, 'exercise_answer') : null,
                'feedback' => $feedback,
                // SPEC-030: the newest guardian review is the effective one.
                'review' => isset($reviews[$row['id']]) ? array_diff_key($reviews[$row['id']][0], ['reviewer' => true]) : null,
            ] + ($guardian ? ['reviews' => $reviews[$row['id']] ?? []] : []);
        }, $rows);
    }

    /** @return array<string,list<array<string,mixed>>> exercise id => reviews, newest first */
    private function reviews(string $familyId, string $studentId, bool $guardian): array
    {
        $rows = $this->db->fetchAllAssociative(
            "SELECT r.exercise_id, r.decision, r.comment_ciphertext, u.email,
                    to_char(r.created_at AT TIME ZONE 'UTC', 'YYYY-MM-DD\"T\"HH24:MI:SS\"Z\"') AS reviewed_at
             FROM study_exercise_review r LEFT JOIN app_user u ON u.id = r.reviewer_id
             WHERE r.family_id = :family AND r.student_id = :student ORDER BY r.created_at DESC, r.id",
            ['family' => $familyId, 'student' => $studentId],
        );
        $reviews = [];
        foreach ($rows as $row) {
            $reviews[(string) $row['exercise_id']][] = [
                'decision' => (string) $row['decision'],
                'comment' => is_string($row['comment_ciphertext'])
                    ? $this->cipher->decrypt($row['comment_ciphertext'], $familyId, $studentId, 'exercise_review') : null,
                'reviewedAt' => (string) $row['reviewed_at'],
                // Only guardians see which guardian account reviewed; NULL once that account is deleted.
                'reviewer' => $guardian && is_string($row['email']) ? $row['email'] : null,
            ];
        }

        return $reviews;
    }

    /** @return array{family:string,student:string}|null */
    private function context(Connection $db, string $userId): ?array
    {
        $row = $db->fetchAssociative(DbalStudentSessionRepository::CONTEXT, ['user' => $userId]);

        return $row === false ? null : ['family' => (string) $row['family_id'], 'student' => (string) $row['student_id']];
    }

    /** @return array{family:string,student:string}|null */
    private function lockedContext(Connection $db, string $userId): ?array
    {
        $familyId = $db->fetchOne('SELECT family_id FROM student_access_account WHERE user_id = :user', ['user' => $userId]);
        if ($familyId === false
            || $db->fetchOne('SELECT id FROM family WHERE id = :id FOR UPDATE', ['id' => $familyId]) === false) {
            return null;
        }

        return $this->context($db, $userId);
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
