<?php

declare(strict_types=1);

namespace AcademIA\Tests\Access;

use AcademIA\Access\StudentSessionRepository;
use AcademIA\Access\StudentSessionService;
use AcademIA\Planning\WeeklyPlanner;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StudentSessionServiceTest extends TestCase
{
    private const ACTIVITY = '00000000-0000-4000-8000-000000000001';

    public function testOverviewAndPlanUseOnlyRepositoryScopedActivities(): void
    {
        $service = new StudentSessionService(self::fakeRepository(true), new WeeklyPlanner());

        $overview = $service->overview('student-user');
        self::assertSame('Demo 4', $overview['alias'] ?? null);
        self::assertCount(1, $overview['activities'] ?? []);

        $plan = $service->weeklyPlan('student-user', '2027-03-15', 60);
        self::assertSame('Own homework', $plan['days'][0]['items'][0]['title'] ?? null);
    }

    public function testRevokedOrUnknownAccountSeesNothing(): void
    {
        $service = new StudentSessionService(self::fakeRepository(false), new WeeklyPlanner());

        self::assertNull($service->overview('student-user'));
        self::assertNull($service->weeklyPlan('student-user', '2027-03-15', 60));
        self::assertNull($service->markAssignment('student-user', self::ACTIVITY, ['status' => 'completed']));
    }

    public function testValidStatusUpdateIsDelegated(): void
    {
        $repository = self::fakeRepository(true);
        $service = new StudentSessionService($repository, new WeeklyPlanner());

        self::assertTrue($service->markAssignment('student-user', strtoupper(self::ACTIVITY), ['status' => 'completed']));
        self::assertSame([self::ACTIVITY, 'completed'], $repository->changed);
    }

    /** @return iterable<string,array{string,array<string,mixed>}> */
    public static function invalidUpdates(): iterable
    {
        yield 'bad id' => ['not-a-uuid', ['status' => 'completed']];
        yield 'unknown status' => [self::ACTIVITY, ['status' => 'graded']];
        yield 'mass assignment' => [self::ACTIVITY, ['status' => 'completed', 'studentId' => self::ACTIVITY]];
        yield 'family injection' => [self::ACTIVITY, ['familyId' => self::ACTIVITY, 'status' => 'completed']];
        yield 'non string' => [self::ACTIVITY, ['status' => true]];
    }

    /** @param array<string,mixed> $data */
    #[DataProvider('invalidUpdates')]
    public function testRejectsInvalidUpdates(string $activityId, array $data): void
    {
        $repository = self::fakeRepository(true);
        try {
            (new StudentSessionService($repository, new WeeklyPlanner()))->markAssignment('u', $activityId, $data);
            self::fail('Invalid update accepted.');
        } catch (InvalidArgumentException) {
            self::assertNull($repository->changed);
        }
    }

    public function testRejectsInvalidWeek(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new StudentSessionService(self::fakeRepository(true), new WeeklyPlanner()))->weeklyPlan('u', '2027-03-16', 60);
    }

    private static function fakeRepository(bool $active): object
    {
        return new class($active) implements StudentSessionRepository {
            /** @var list<string>|null */
            public ?array $changed = null;

            public function __construct(private bool $active)
            {
            }

            public function contextFor(string $userId): ?array
            {
                return $this->active ? ['familyId' => 'f', 'studentId' => 's', 'alias' => 'Demo 4'] : null;
            }

            public function listActivities(string $userId): ?array
            {
                return $this->active ? [[
                    'id' => '00000000-0000-4000-8000-000000000001', 'subjectId' => 'x', 'studentId' => 's',
                    'kind' => 'assignment', 'title' => 'Own homework', 'dueDate' => '2027-03-17', 'status' => 'pending',
                ]] : null;
            }

            public function changeAssignmentStatus(string $userId, string $activityId, string $status): ?bool
            {
                $this->changed = [$activityId, $status];

                return $this->active ? true : null;
            }
        };
    }
}
