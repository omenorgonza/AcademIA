<?php

declare(strict_types=1);

namespace AcademIA\Tests\Planning;

use AcademIA\Planning\Activity;
use AcademIA\Planning\ActivityKind;
use AcademIA\Planning\DailyPlanner;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DailyPlannerTest extends TestCase
{
    public function testPriorityAndDeadlineComeBeforeReview(): void
    {
        $planner = new DailyPlanner();
        $plan = $planner->plan([
            new Activity('r', 'Repaso', ActivityKind::Review, 10),
            new Activity('e', 'Examen', ActivityKind::ExamPreparation, 20),
            new Activity('late', 'Entrega viernes', ActivityKind::Assignment, 10, new DateTimeImmutable('2026-11-20')),
            new Activity('early', 'Entrega mañana', ActivityKind::Assignment, 10, new DateTimeImmutable('2026-11-19')),
        ], 60);

        self::assertSame(['early', 'late', 'e', 'r'], array_map(
            static fn (Activity $activity): string => $activity->id,
            $plan->scheduled,
        ));
        self::assertSame(50, $plan->minutesUsed);
    }

    public function testOverloadKeepsMandatoryTasksVisible(): void
    {
        $plan = (new DailyPlanner())->plan([
            new Activity('a', 'Deberes', ActivityKind::Assignment, 40),
            new Activity('e', 'Preparar examen', ActivityKind::ExamPreparation, 35),
            new Activity('r', 'Repaso', ActivityKind::Review, 20),
        ], 60);

        self::assertSame(['a', 'r'], array_map(
            static fn (Activity $activity): string => $activity->id,
            $plan->scheduled,
        ));
        self::assertSame(['e'], array_map(
            static fn (Activity $activity): string => $activity->id,
            $plan->pending,
        ));
        self::assertTrue($plan->hasOverload());
        self::assertSame(60, $plan->minutesUsed);
    }

    public function testDuplicateActivitiesAreRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new DailyPlanner())->plan([
            new Activity('same', 'A', ActivityKind::Review, 10),
            new Activity('same', 'B', ActivityKind::Review, 10),
        ], 20);
    }

    public function testInvalidBudgetIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new DailyPlanner())->plan([], -1);
    }

    public function testStableOrderForEqualPriorities(): void
    {
        $plan = (new DailyPlanner())->plan([
            new Activity('one', 'Uno', ActivityKind::Reinforcement, 5),
            new Activity('two', 'Dos', ActivityKind::Reinforcement, 5),
        ], 20);
        self::assertSame(['one', 'two'], array_map(
            static fn (Activity $activity): string => $activity->id,
            $plan->scheduled,
        ));
    }
}
