<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Curriculum\CurriculumHasDependencies;
use AcademIA\Curriculum\CurriculumRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use DomainException;

final readonly class DbalCurriculumRepository implements CurriculumRepository
{
    private const TABLES = ['course' => 'study_course', 'subject' => 'study_subject', 'topic' => 'study_topic'];

    // An entry is usable for new work only if it and every ancestor are not archived.
    private const ACTIVE_COURSE = 'SELECT 1 FROM study_course WHERE family_id=:family AND id=:id AND archived_at IS NULL';
    private const ACTIVE_SUBJECT = 'SELECT 1 FROM study_subject s JOIN study_course c
        ON c.family_id=s.family_id AND c.id=s.course_id
        WHERE s.family_id=:family AND s.id=:id AND s.archived_at IS NULL AND c.archived_at IS NULL';

    // Rows that would be lost or orphaned by a deletion; any match means 409.
    private const DEPENDENCIES = [
        'course' => ['SELECT 1 FROM study_subject WHERE family_id=:family AND course_id=:id LIMIT 1'],
        'subject' => [
            'SELECT 1 FROM study_topic WHERE family_id=:family AND subject_id=:id LIMIT 1',
            'SELECT 1 FROM study_enrollment WHERE family_id=:family AND subject_id=:id LIMIT 1',
            'SELECT 1 FROM study_activity WHERE family_id=:family AND subject_id=:id LIMIT 1',
        ],
        'topic' => [
            'SELECT 1 FROM study_activity WHERE family_id=:family AND topic_id=:id LIMIT 1',
            'SELECT 1 FROM study_exercise WHERE family_id=:family AND topic_id=:id LIMIT 1',
        ],
    ];

    // Topics whose validation an archived parent voids (SPEC-029).
    private const CLEAR_VALIDATION = [
        'subject' => 'UPDATE study_topic SET validated_at=NULL WHERE family_id=:family AND subject_id=:id',
        'course' => 'UPDATE study_topic t SET validated_at=NULL FROM study_subject s
            WHERE s.family_id=t.family_id AND s.id=t.subject_id AND t.family_id=:family AND s.course_id=:id',
    ];

    public function __construct(private Connection $db)
    {
    }

    private function authorized(Connection $db, string $actorId, string $familyId): bool
    {
        return $db->fetchOne(
            "SELECT 1 FROM family_membership m INNER JOIN app_user u ON u.id=m.user_id
             WHERE m.family_id=:family AND m.user_id=:actor AND m.role='guardian'
             AND m.is_active=TRUE AND u.is_active=TRUE",
            ['family' => $familyId, 'actor' => $actorId],
        ) !== false;
    }

    /** Same lock order as every guardian mutation: family row first, then membership check. */
    private function locked(Connection $db, string $actorId, string $familyId): bool
    {
        return $db->fetchOne('SELECT id FROM family WHERE id=:family FOR UPDATE', ['family' => $familyId]) !== false
            && $this->authorized($db, $actorId, $familyId);
    }

    public function snapshot(string $actorId, string $familyId): ?array
    {
        if (!$this->authorized($this->db, $actorId, $familyId)) {
            return null;
        }

        $list = function (string $sql) use ($familyId): array {
            return array_map(
                static function (array $row): array {
                    foreach (['archived', 'validated'] as $flag) {
                        if (array_key_exists($flag, $row)) {
                            $row[$flag] = (int) $row[$flag] === 1;
                        }
                    }
                    return $row;
                },
                $this->db->fetchAllAssociative($sql, ['family' => $familyId]),
            );
        };
        $archived = '(archived_at IS NOT NULL)::int AS archived';

        return [
            'courses' => $list("SELECT id, name, $archived FROM study_course WHERE family_id=:family ORDER BY name, id"),
            'subjects' => $list("SELECT id, course_id AS \"courseId\", name, $archived
                FROM study_subject WHERE family_id=:family ORDER BY name, id"),
            'topics' => $list("SELECT id, subject_id AS \"subjectId\", name, $archived,
                (validated_at IS NOT NULL)::int AS validated FROM study_topic WHERE family_id=:family ORDER BY name, id"),
            'enrollments' => $list('SELECT subject_id AS "subjectId", student_id AS "studentId"
                FROM study_enrollment WHERE family_id=:family ORDER BY subject_id, student_id'),
        ];
    }

    public function create(string $actorId, string $familyId, string $kind, array $data): ?string
    {
        return $this->db->transactional(function (Connection $db) use ($actorId, $familyId, $kind, $data): ?string {
            if (!$this->locked($db, $actorId, $familyId)) {
                return null;
            }

            // Archived parents are no longer offered for new children (SPEC-026).
            if ($kind === 'subject' && !$this->exists($db, self::ACTIVE_COURSE, $data['courseId'], $familyId)) {
                return null;
            }
            if (in_array($kind, ['topic', 'enrollment'], true)
                && !$this->exists($db, self::ACTIVE_SUBJECT, $data['subjectId'], $familyId)) {
                return null;
            }

            if ($kind === 'enrollment') {
                if ($db->fetchOne(
                    'SELECT 1 FROM demo_student_registration WHERE family_id=:family AND student_id=:student',
                    ['family' => $familyId, 'student' => $data['studentId']],
                ) === false) {
                    return null;
                }

                try {
                    $db->insert('study_enrollment', [
                        'family_id' => $familyId,
                        'subject_id' => $data['subjectId'],
                        'student_id' => $data['studentId'],
                    ]);
                } catch (UniqueConstraintViolationException) {
                    throw new DomainException('Student already enrolled.');
                }

                return $data['subjectId'];
            }

            $bytes = random_bytes(16);
            $bytes[6] = chr((ord($bytes[6]) & 15) | 64);
            $bytes[8] = chr((ord($bytes[8]) & 63) | 128);
            $hex = bin2hex($bytes);
            $id = sprintf('%s-%s-%s-%s-%s', substr($hex, 0, 8), substr($hex, 8, 4),
                substr($hex, 12, 4), substr($hex, 16, 4), substr($hex, 20));

            $row = match ($kind) {
                'course' => ['id' => $id, 'family_id' => $familyId, 'name' => $data['name']],
                'subject' => [
                    'id' => $id, 'family_id' => $familyId,
                    'course_id' => $data['courseId'], 'name' => $data['name'],
                ],
                'topic' => [
                    'id' => $id, 'family_id' => $familyId,
                    'subject_id' => $data['subjectId'], 'name' => $data['name'],
                ],
            };
            $db->insert(self::TABLES[$kind], $row);

            return $id;
        });
    }

    public function update(string $actorId, string $familyId, string $kind, string $id, array $change): ?bool
    {
        $table = self::TABLES[$kind] ?? null;
        if ($table === null) {
            return null;
        }

        return $this->db->transactional(function (Connection $db) use ($actorId, $familyId, $kind, $table, $id, $change): ?bool {
            if (!$this->locked($db, $actorId, $familyId)) {
                return null;
            }

            // Archiving or validating twice keeps the first timestamp; undoing clears it.
            // A renamed or archived topic needs validating again, so restoring it revives nothing (SPEC-029).
            $set = match (true) {
                array_key_exists('name', $change) && $kind === 'topic'
                    => 'validated_at=CASE WHEN name=:name THEN validated_at END, name=:name',
                array_key_exists('name', $change) => 'name=:name',
                array_key_exists('validated', $change) => $change['validated']
                    ? 'validated_at=COALESCE(validated_at, NOW())' : 'validated_at=NULL',
                $change['archived'] && $kind === 'topic' => 'archived_at=COALESCE(archived_at, NOW()), validated_at=NULL',
                $change['archived'] => 'archived_at=COALESCE(archived_at, NOW())',
                default => 'archived_at=NULL',
            };
            $params = ['family' => $familyId, 'id' => $id];
            if (array_key_exists('name', $change)) {
                $params['name'] = $change['name'];
            }
            $updated = $db->executeStatement("UPDATE $table SET $set WHERE family_id=:family AND id=:id", $params);
            if ($updated === 1 && ($change['archived'] ?? false) === true && $kind !== 'topic') {
                // Archiving a subject or course also clears the validation of the topics below it.
                $db->executeStatement(self::CLEAR_VALIDATION[$kind], ['family' => $familyId, 'id' => $id]);
            }

            return $updated === 1 ? true : null;
        });
    }

    public function delete(string $actorId, string $familyId, string $kind, string $id): ?bool
    {
        $table = self::TABLES[$kind] ?? null;
        if ($table === null) {
            return null;
        }

        return $this->db->transactional(function (Connection $db) use ($actorId, $familyId, $kind, $table, $id): ?bool {
            if (!$this->locked($db, $actorId, $familyId)
                || !$this->exists($db, "SELECT 1 FROM $table WHERE family_id=:family AND id=:id", $id, $familyId)) {
                return null;
            }
            // Cascading FKs would silently drop activities: refuse while anything depends on it.
            foreach (self::DEPENDENCIES[$kind] as $sql) {
                if ($this->exists($db, $sql, $id, $familyId)) {
                    throw new CurriculumHasDependencies('Curriculum entry still in use.');
                }
            }

            try {
                $db->executeStatement("DELETE FROM $table WHERE family_id=:family AND id=:id",
                    ['family' => $familyId, 'id' => $id]);
            } catch (ForeignKeyConstraintViolationException) {
                throw new CurriculumHasDependencies('Curriculum entry still in use.');
            }

            return true;
        });
    }

    private function exists(Connection $db, string $sql, string $id, string $familyId): bool
    {
        return $db->fetchOne($sql, ['family' => $familyId, 'id' => $id]) !== false;
    }
}
