<?php

declare(strict_types=1);

namespace AcademIA\Planning;

final readonly class DailyPlan
{
    /**
     * @param list<Activity> $scheduled
     * @param list<Activity> $pending
     */
    public function __construct(
        public array $scheduled,
        public array $pending,
        public int $minutesUsed,
        public int $minutesAvailable,
    ) {
    }

    public function hasOverload(): bool
    {
        foreach ($this->pending as $activity) {
            if ($activity->kind === ActivityKind::Assignment || $activity->kind === ActivityKind::ExamPreparation) {
                return true;
            }
        }

        return false;
    }
}
