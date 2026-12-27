<?php

declare(strict_types=1);

namespace AcademIA\Access;

use AcademIA\Planning\WeeklyPlanner;
use InvalidArgumentException;

/** Read own plan and mark own homework; no other capability is granted to a student session. */
final readonly class StudentSessionService
{
    public function __construct(private StudentSessionRepository $repository, private WeeklyPlanner $planner)
    {
    }

    /** @return array{alias:string,activities:list<array<string,string>>}|null */
    public function overview(string $userId): ?array
    {
        $context = $this->repository->contextFor($userId);
        $activities = $context === null ? null : $this->repository->listActivities($userId);

        return $activities === null ? null : ['alias' => $context['alias'], 'activities' => $activities];
    }

    /** @throws InvalidArgumentException for an invalid week or budget */
    public function weeklyPlan(string $userId, string $weekStart, int $dailyMinutes): ?array
    {
        $activities = $this->repository->listActivities($userId);

        return $activities === null ? null : $this->planner->plan($activities, $weekStart, $dailyMinutes);
    }

    /** @param array<string,mixed> $data */
    public function markAssignment(string $userId, string $activityId, array $data): ?bool
    {
        if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $activityId) !== 1
            || array_keys($data) !== ['status']
            || !in_array($data['status'], ['pending', 'completed'], true)) {
            throw new InvalidArgumentException('Invalid status update.');
        }

        return $this->repository->changeAssignmentStatus($userId, strtolower($activityId), $data['status']);
    }
}
