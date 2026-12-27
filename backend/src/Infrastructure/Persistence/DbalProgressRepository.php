<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Privacy\AcademicFieldCipher;
use AcademIA\Progress\ProgressRepository;
use AcademIA\Progress\ReviewLimitReached;
use Doctrine\DBAL\Connection;

/** SPEC-030: facts for the progress summary and append-only guardian reviews. */
final readonly class DbalProgressRepository implements ProgressRepository
{
    // Newest review of each exercise; the older ones are the audit trail.
    private const LATEST_REVIEW = '(SELECT r.decision FROM study_exercise_review r
        WHERE r.family_id = x.family_id AND r.student_id = x.student_id AND r.exercise_id = x.id
        ORDER BY r.created_at DESC, r.id LIMIT 1)';

    public function __construct(private Connection $db, private AcademicFieldCipher $cipher)
    {
    }

    public function studentFacts(string $studentUserId): ?array
    {
        $row = $this->db->fetchAssociative(DbalStudentSessionRepository::CONTEXT, ['user' => $studentUserId]);

        return $row === false ? null : $this->facts((string) $row['family_id'], (string) $row['student_id']);
    }

    public function guardianFacts(string $actorId, string $familyId, string $studentId): ?array
    {
        return $this->guardian($this->db, $actorId, $familyId, $studentId) ? $this->facts($familyId, $studentId) : null;
    }

    public function saveReview(
        string $actorId, string $familyId, string $studentId, string $exerciseId, string $decision, ?string $comment,
    ): ?string {
        return $this->db->transactional(function (Connection $db) use (
            $actorId, $familyId, $studentId, $exerciseId, $decision, $comment,
        ): ?string {
            // Same lock order as every other family mutation: family row first, then re-check the guardian.
            if ($db->fetchOne('SELECT id FROM family WHERE id = :id FOR UPDATE', ['id' => $familyId]) === false
                || !$this->guardian($db, $actorId, $familyId, $studentId)) {
                return null;
            }
            $key = ['family' => $familyId, 'student' => $studentId, 'id' => $exerciseId];
            $answered = $db->fetchOne('SELECT 1 FROM study_exercise WHERE family_id = :family AND student_id = :student
                AND id = :id AND answered_at IS NOT NULL', $key);
            if ($answered === false) {
                return null;
            }
            $reviews = (int) $db->fetchOne('SELECT count(*) FROM study_exercise_review
                WHERE family_id = :family AND student_id = :student AND exercise_id = :id', $key);
            if ($reviews >= self::MAX_REVIEWS) {
                throw new ReviewLimitReached('review_limit_reached');
            }
            $id = self::uuid();
            $db->insert('study_exercise_review', [
                'id' => $id, 'family_id' => $familyId, 'student_id' => $studentId, 'exercise_id' => $exerciseId,
                'reviewer_id' => $actorId, 'decision' => $decision,
                // Only ciphertext bound to family, student and field is persisted.
                'comment_ciphertext' => $comment === null ? null
                    : $this->cipher->encrypt($comment, $familyId, $studentId, 'exercise_review'),
            ]);

            return $id;
        });
    }

    /** @return array{exercises:list<array<string,mixed>>,activities:list<array<string,mixed>>} */
    private function facts(string $familyId, string $studentId): array
    {
        $params = ['family' => $familyId, 'student' => $studentId];
        $rows = $this->db->fetchAllAssociative(
            "SELECT x.topic_id, tp.name AS topic_name, s.name AS subject_name, x.feedback_ciphertext,
                    to_char(x.answered_at AT TIME ZONE 'UTC', 'YYYY-MM-DD') AS answered_on,
                    (" . DbalExerciseRepository::CURRENT . ')::int AS is_current, ' . self::LATEST_REVIEW . ' AS review
             FROM study_exercise x
             JOIN study_topic tp ON tp.family_id = x.family_id AND tp.id = x.topic_id
             JOIN study_subject s ON s.family_id = x.family_id AND s.id = x.subject_id
             WHERE x.family_id = :family AND x.student_id = :student
             ORDER BY x.created_at, x.id',
            $params,
        );
        $exercises = array_map(function (array $row) use ($familyId, $studentId): array {
            $answered = is_string($row['feedback_ciphertext']);
            // Feedback is decrypted only to count the criteria met; nothing of it leaves this method.
            $feedback = $answered ? json_decode(
                $this->cipher->decrypt($row['feedback_ciphertext'], $familyId, $studentId, 'exercise_feedback'),
                true, 8, JSON_THROW_ON_ERROR,
            ) : ['criteria' => []];

            return [
                'topicId' => (string) $row['topic_id'], 'topicName' => (string) $row['topic_name'],
                'subjectName' => (string) $row['subject_name'],
                'status' => $answered ? 'answered' : ((int) $row['is_current'] === 1 ? 'proposed' : 'voided'),
                'answeredOn' => is_string($row['answered_on']) ? $row['answered_on'] : null,
                'criteria' => array_map(static fn (array $item): bool => $item['met'] === true, $feedback['criteria']),
                'review' => is_string($row['review']) ? $row['review'] : null,
            ];
        }, $rows);

        $activities = array_map(static fn (array $row): array => [
            'kind' => (string) $row['kind'], 'status' => (string) $row['status'], 'hasNote' => (int) $row['has_note'] === 1,
        ], $this->db->fetchAllAssociative(
            'SELECT a.kind, a.status, EXISTS (SELECT 1 FROM study_private_note n
                    WHERE n.family_id = a.family_id AND n.activity_id = a.id)::int AS has_note
             FROM study_activity a WHERE a.family_id = :family AND a.student_id = :student',
            $params,
        ));

        return ['exercises' => $exercises, 'activities' => $activities];
    }

    private function guardian(Connection $db, string $actorId, string $familyId, string $studentId): bool
    {
        return $db->fetchOne(DbalExerciseRepository::GUARDIAN,
            ['family' => $familyId, 'student' => $studentId, 'actor' => $actorId]) !== false;
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
        $bytes[8] = chr((ord($bytes[8]) & 63) | 128);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
