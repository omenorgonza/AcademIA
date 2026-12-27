<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Persistence;

use AcademIA\Privacy\AccessLog;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;

/** SPEC-032: one row per successful read; the role comes from the membership, not from the request. */
final readonly class DbalAccessLog implements AccessLog
{
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/iD';

    public function __construct(private Connection $db)
    {
    }

    public function recordGuardianRead(
        string $actorId, string $familyId, string $resource, ?string $studentId, ?string $activityId,
        ?string $resourceId = null,
    ): bool {
        if (preg_match(self::UUID, $familyId) !== 1) {
            return false;
        }
        // The owner of a routed activity/resource wins over any studentId; foreign or unknown ids stay NULL.
        [$table, $column, $reference] = match (true) {
            $activityId !== null => ['study_activity', 'student_id', $activityId],
            $resourceId !== null => ['academic_resource', 'student_id', $resourceId],
            default => ['student_profile', 'id', $studentId],
        };

        return $this->db->executeStatement(
            "INSERT INTO academic_access_log (family_id, student_id, actor_id, actor_role, resource)
             SELECT m.family_id,
                    (SELECT o.$column FROM $table o WHERE o.family_id = m.family_id AND o.id = CAST(:ref AS uuid)),
                    m.user_id, m.role, CAST(:resource AS varchar)
             FROM family_membership m WHERE m.family_id = :family AND m.user_id = :actor",
            ['family' => $familyId, 'actor' => $actorId, 'resource' => self::resource($resource),
                'ref' => self::uuidOrNull($reference)],
        ) === 1;
    }

    public function recordStudentRead(string $studentUserId, string $resource): bool
    {
        return $this->db->executeStatement(
            "INSERT INTO academic_access_log (family_id, student_id, actor_id, actor_role, resource)
             SELECT a.family_id, a.student_id, a.user_id, 'student', CAST(:resource AS varchar)
             FROM student_access_account a WHERE a.user_id = :user",
            ['user' => $studentUserId, 'resource' => self::resource($resource)],
        ) === 1;
    }

    private static function resource(string $resource): string
    {
        if (!in_array($resource, self::RESOURCES, true)) {
            throw new InvalidArgumentException('Unknown academic resource.');
        }

        return $resource;
    }

    private static function uuidOrNull(?string $id): ?string
    {
        return $id !== null && preg_match(self::UUID, $id) === 1 ? strtolower($id) : null;
    }
}
