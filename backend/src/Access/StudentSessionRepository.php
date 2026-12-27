<?php

declare(strict_types=1);

namespace AcademIA\Access;

/** Every method re-derives family and student from the account; clients never choose them. */
interface StudentSessionRepository
{
    /** @return array{familyId:string,studentId:string,alias:string}|null */
    public function contextFor(string $userId): ?array;

    /** @return list<array<string,string>>|null own activities only; null when access is not active */
    public function listActivities(string $userId): ?array;

    /** @return bool|null true updated; null when not an own assignment or access is not active */
    public function changeAssignmentStatus(string $userId, string $activityId, string $status): ?bool;
}
