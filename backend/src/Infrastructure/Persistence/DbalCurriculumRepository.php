<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Curriculum\CurriculumRepository;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use DomainException;

final readonly class DbalCurriculumRepository implements CurriculumRepository
{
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

    public function snapshot(string $actorId, string $familyId): ?array
    {
        if (!$this->authorized($this->db, $actorId, $familyId)) {
            return null;
        }

        $list = function (string $sql) use ($familyId): array {
            return $this->db->fetchAllAssociative($sql, ['family' => $familyId]);
        };

        return [
            'courses' => $list('SELECT id, name FROM study_course WHERE family_id=:family ORDER BY name, id'),
            'subjects' => $list('SELECT id, course_id AS "courseId", name FROM study_subject WHERE family_id=:family ORDER BY name, id'),
            'topics' => $list('SELECT id, subject_id AS "subjectId", name FROM study_topic WHERE family_id=:family ORDER BY name, id'),
            'enrollments' => $list('SELECT subject_id AS "subjectId", student_id AS "studentId"
                FROM study_enrollment WHERE family_id=:family ORDER BY subject_id, student_id'),
        ];
    }

    public function create(string $actorId, string $familyId, string $kind, array $data): ?string
    {
        return $this->db->transactional(function (Connection $db) use ($actorId, $familyId, $kind, $data): ?string {
            if ($db->fetchOne('SELECT id FROM family WHERE id=:family FOR UPDATE', ['family' => $familyId]) === false
                || !$this->authorized($db, $actorId, $familyId)) {
                return null;
            }

            if ($kind === 'subject' && !$this->belongsTo($db, 'study_course', $data['courseId'], $familyId)) {
                return null;
            }
            if (in_array($kind, ['topic', 'enrollment'], true)
                && !$this->belongsTo($db, 'study_subject', $data['subjectId'], $familyId)) {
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
            $table = match ($kind) {
                'course' => 'study_course',
                'subject' => 'study_subject',
                'topic' => 'study_topic',
            };
            $db->insert($table, $row);

            return $id;
        });
    }

    private function belongsTo(Connection $db, string $table, string $id, string $familyId): bool
    {
        return $db->fetchOne(
            "SELECT 1 FROM $table WHERE family_id=:family AND id=:id",
            ['family' => $familyId, 'id' => $id],
        ) !== false;
    }
}
