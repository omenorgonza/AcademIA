<?php

declare(strict_types=1);

namespace AcademIA\Tests\Planning;

use AcademIA\Planning\WeeklyPlanner;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class WeeklyPlannerTest extends TestCase
{
    private function activity(string $id, string $kind, string $due, string $status = 'pending'): array
    {
        return ['id' => $id, 'kind' => $kind, 'title' => 'Actividad de prueba',
            'dueDate' => $due, 'status' => $status];
    }

    public function testPlansPendingInDeadlineOrderWithoutExceedingDailyCapacity(): void
    {
        $result = (new WeeklyPlanner())->plan([
            $this->activity('later', 'assignment', '2026-11-27'),
            $this->activity('exam', 'exam', '2026-11-23'),
            $this->activity('done', 'assignment', '2026-11-23', 'completed'),
            $this->activity('early', 'assignment', '2026-11-23'),
        ], '2026-11-23', 60);

        self::assertCount(7, $result['days']);
        self::assertSame(['exam'], array_column($result['days'][0]['items'], 'id'));
        self::assertSame(45, $result['days'][0]['minutesUsed']);
        self::assertSame(['early'], array_column($result['unscheduled'], 'id'));
        self::assertSame('insufficient_capacity_before_deadline', $result['unscheduled'][0]['reason']);
        self::assertSame(['later'], array_column($result['days'][1]['items'], 'id'));
        self::assertSame(0, $result['days'][6]['minutesUsed']);
    }

    public function testFlagsOverdueWorkAndDoesNotRescheduleCompletedItems(): void
    {
        $result = (new WeeklyPlanner())->plan([
            $this->activity('overdue', 'assignment', '2026-11-20'),
            $this->activity('completed', 'exam', '2026-11-24', 'completed'),
        ], '2026-11-23', 45);
        self::assertCount(1, $result['unscheduled']);
        self::assertSame('overdue', $result['unscheduled'][0]['reason']);
        self::assertSame(0, array_sum(array_column($result['days'], 'minutesUsed')));
    }

    public function testDeterministicOrderingOnEqualDeadlines(): void
    {
        $result = (new WeeklyPlanner())->plan([
            $this->activity('z', 'assignment', '2026-11-25'),
            $this->activity('a', 'assignment', '2026-11-25'),
        ], '2026-11-23', 60);
        self::assertSame(['a', 'z'], array_column($result['days'][0]['items'], 'id'));
    }

    public function testRejectsDuplicateIdentifiers(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new WeeklyPlanner())->plan([
            $this->activity('same', 'exam', '2026-11-24'),
            $this->activity('same', 'assignment', '2026-11-25'),
        ], '2026-11-23', 60);
    }

    public function testRejectsInvalidWeekAndDailyBudget(): void
    {
        foreach ([['2026-11-24', 60], ['2026-02-30', 60], ['2026-11-23', 0],
            ['2026-11-23', 181]] as [$week, $budget]) {
            try {
                (new WeeklyPlanner())->plan([], $week, $budget);
                self::fail('Expected invalid input rejection.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }
}
