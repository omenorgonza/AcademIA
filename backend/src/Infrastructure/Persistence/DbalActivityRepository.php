<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Activities\ActivityRepository;
use Doctrine\DBAL\Connection;

final readonly class DbalActivityRepository implements ActivityRepository
{
    public function __construct(private Connection $db)
    {
    }

    private function authorized(Connection $db, string $actorId, string $familyId): bool
    {
        return $db->fetchOne(
            "SELECT 1 FROM family_membership m JOIN app_user u ON u.id=m.user_id
             WHERE m.family_id=:family AND m.user_id=:actor AND m.role='guardian'
               AND m.is_active=TRUE AND u.is_active=TRUE",
            ['family' => $familyId, 'actor' => $actorId],
        ) !== false;
    }

    public function listForGuardian(string $actorId, string $familyId): ?array
    {
        if (!$this->authorized($this->db, $actorId, $familyId)) {
            return null;
        }

        // SPEC-027: only whether a note exists; its ciphertext is never read here.
        $rows = $this->db->fetchAllAssociative(
            'SELECT a.id, a.subject_id AS "subjectId", a.student_id AS "studentId", a.topic_id AS "topicId",
                    a.kind, a.title, a.due_date::text AS "dueDate", a.status,
                    EXISTS (SELECT 1 FROM study_private_note n
                            WHERE n.family_id=a.family_id AND n.activity_id=a.id)::int AS "hasNote"
             FROM study_activity a WHERE a.family_id=:family ORDER BY a.due_date, a.id',
            ['family' => $familyId],
        );

        return array_map(
            static fn (array $row): array => array_replace($row, ['hasNote' => (int) $row['hasNote'] === 1]),
            $rows,
        );
    }

    public function create(string $actorId, string $familyId, array $payload): ?string
    {
        return $this->db->transactional(function (Connection $db) use ($actorId, $familyId, $payload): ?string {
            if ($db->fetchOne('SELECT id FROM family WHERE id=:family FOR UPDATE', ['family' => $familyId]) === false
                || !$this->authorized($db, $actorId, $familyId)) {
                return null;
            }

            // New work only on active (non-archived) subjects, courses and topics (SPEC-026).
            $enrolled = $db->fetchOne(
                'SELECT 1 FROM study_enrollment e
                 JOIN demo_student_registration d ON d.family_id=e.family_id
                      AND d.student_id=e.student_id
                 JOIN study_subject s ON s.family_id=e.family_id AND s.id=e.subject_id AND s.archived_at IS NULL
                 JOIN study_course c ON c.family_id=s.family_id AND c.id=s.course_id AND c.archived_at IS NULL
                 WHERE e.family_id=:family AND e.subject_id=:subject AND e.student_id=:student',
                [
                    'family' => $familyId,
                    'subject' => $payload['subjectId'],
                    'student' => $payload['studentId'],
                ],
            );
            $topicId = $payload['topicId'] ?? null;
            if ($enrolled === false || ($topicId !== null && $db->fetchOne(
                'SELECT 1 FROM study_topic WHERE family_id=:family AND subject_id=:subject
                 AND id=:topic AND archived_at IS NULL',
                ['family' => $familyId, 'subject' => $payload['subjectId'], 'topic' => $topicId],
            ) === false)) {
                return null;
            }

            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
            $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
            $hex = bin2hex($bytes);
            $id = sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4),
                substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20));

            $db->insert('study_activity', [
                'id' => $id, 'family_id' => $familyId,
                'subject_id' => $payload['subjectId'], 'student_id' => $payload['studentId'],
                'topic_id' => $topicId, 'kind' => $payload['kind'], 'title' => $payload['title'],
                'due_date' => $payload['dueDate'], 'status' => 'pending',
            ]);

            return $id;
        });
    }

    public function changeStatus(string $actorId, string $familyId, string $activityId, string $status): ?bool
    {
        return $this->db->transactional(function (Connection $db) use (
            $actorId, $familyId, $activityId, $status,
        ): ?bool {
            if ($db->fetchOne('SELECT id FROM family WHERE id=:family FOR UPDATE', ['family' => $familyId]) === false
                || !$this->authorized($db, $actorId, $familyId)) {
                return null;
            }

            $updated = $db->executeStatement(
                "UPDATE study_activity SET status=:status,
                    completed_at = CASE WHEN :statusForTimestamp = 'completed' THEN
                        COALESCE(completed_at, NOW()) ELSE NULL END
                 WHERE id=:id AND family_id=:family",
                [
                    'status' => $status, 'statusForTimestamp' => $status,
                    'id' => $activityId, 'family' => $familyId,
                ],
            );
            return $updated === 1 ? true : null;
        });
    }

    public function update(string $actorId, string $familyId, string $activityId, array $changes): ?bool
    {
        // Column names come from this fixed map, never from the request.
        $sets = [];
        $params = ['id' => $activityId, 'family' => $familyId];
        foreach (['title' => 'title', 'dueDate' => 'due_date'] as $key => $column) {
            if (array_key_exists($key, $changes)) {
                $sets[] = "$column=:$key";
                $params[$key] = $changes[$key];
            }
        }
        if ($sets === []) {
            return null;
        }

        return $this->mutate($actorId, $familyId, static fn (Connection $db): int => (int) $db->executeStatement(
            'UPDATE study_activity SET ' . implode(', ', $sets) . ' WHERE id=:id AND family_id=:family', $params,
        ));
    }

    public function delete(string $actorId, string $familyId, string $activityId): ?bool
    {
        return $this->mutate($actorId, $familyId, static fn (Connection $db): int => (int) $db->executeStatement(
            'DELETE FROM study_activity WHERE id=:id AND family_id=:family',
            ['id' => $activityId, 'family' => $familyId],
        ));
    }

    /** Locks the family row, rechecks the guardian and runs one single-row statement. */
    private function mutate(string $actorId, string $familyId, callable $statement): ?bool
    {
        return $this->db->transactional(function (Connection $db) use ($actorId, $familyId, $statement): ?bool {
            if ($db->fetchOne('SELECT id FROM family WHERE id=:family FOR UPDATE', ['family' => $familyId]) === false
                || !$this->authorized($db, $actorId, $familyId)) {
                return null;
            }

            return $statement($db) === 1 ? true : null;
        });
    }
}
