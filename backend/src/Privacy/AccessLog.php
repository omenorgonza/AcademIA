<?php

declare(strict_types=1);

namespace AcademIA\Privacy;

/** SPEC-032: append-only record of reads of academic data; never stores content. */
interface AccessLog
{
    public const RESOURCES = [
        'demo_students', 'curriculum', 'activities', 'activity_note', 'weekly_plan', 'resource_access',
        'exercises', 'progress', 'student_overview', 'student_plan', 'export', 'erasure',
    ];

    /** Student comes from the route, or from the activity when only that is known. False: nothing written. */
    public function recordGuardianRead(
        string $actorId, string $familyId, string $resource, ?string $studentId, ?string $activityId,
    ): bool;

    /** Family and student come from the code-only account, never from the request. */
    public function recordStudentRead(string $studentUserId, string $resource): bool;
}
