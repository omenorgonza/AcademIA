<?php

declare(strict_types=1);

namespace AcademIA\Planning;

use InvalidArgumentException;

final class DailyPlanner
{
    /**
     * @param list<Activity> $activities
     */
    public function plan(array $activities, int $budgetMinutes): DailyPlan
    {
        if ($budgetMinutes < 0) {
            throw new InvalidArgumentException('Daily budget cannot be negative.');
        }

        $indexed = [];
        $ids = [];

        foreach ($activities as $index => $activity) {
            if (isset($ids[$activity->id])) {
                throw new InvalidArgumentException('Activity ids must be unique.');
            }

            $ids[$activity->id] = true;
            $indexed[] = ['index' => $index, 'activity' => $activity];
        }

        usort($indexed, static function (array $a, array $b): int {
            $left = $a['activity'];
            $right = $b['activity'];
            $priority = $left->kind->priority() <=> $right->kind->priority();

            if ($priority !== 0) {
                return $priority;
            }

            $leftDue = $left->dueAt?->getTimestamp() ?? PHP_INT_MAX;
            $rightDue = $right->dueAt?->getTimestamp() ?? PHP_INT_MAX;

            return ($leftDue <=> $rightDue) ?: ($a['index'] <=> $b['index']);
        });

        $scheduled = [];
        $pending = [];
        $used = 0;

        foreach ($indexed as $item) {
            $activity = $item['activity'];
            if ($activity->durationMinutes <= $budgetMinutes - $used) {
                $scheduled[] = $activity;
                $used += $activity->durationMinutes;
            } else {
                $pending[] = $activity;
            }
        }

        return new DailyPlan($scheduled, $pending, $used, $budgetMinutes);
    }
}
