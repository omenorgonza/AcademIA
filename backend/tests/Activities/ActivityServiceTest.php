<?php

declare(strict_types=1);

namespace AcademIA\Tests\Activities;

use AcademIA\Activities\ActivityRepository;
use AcademIA\Activities\ActivityService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActivityServiceTest extends TestCase
{
    private const UUID = '00000000-0000-4000-8000-000000000713';

    private function service(array &$calls): ActivityService
    {
        $repository = new class($calls) implements ActivityRepository {
            public function __construct(private array &$calls) {}
            public function listForGuardian(string $actorId, string $familyId): ?array { return []; }
            public function create(string $actorId, string $familyId, array $payload): ?string
            {
                $this->calls[] = ['create', $actorId, $familyId, $payload];
                return 'new-uuid';
            }
            public function changeStatus(string $actorId, string $familyId, string $activityId, string $status): ?bool
            {
                $this->calls[] = ['status', $actorId, $familyId, $activityId, $status];
                return true;
            }
            public function update(string $actorId, string $familyId, string $activityId, array $changes): ?bool
            {
                $this->calls[] = ['update', $actorId, $familyId, $activityId, $changes];
                return true;
            }
            public function delete(string $actorId, string $familyId, string $activityId): ?bool
            {
                $this->calls[] = ['delete', $actorId, $familyId, $activityId];
                return true;
            }
        };

        return new ActivityService($repository);
    }

    public function testValidatesAndDelegatesAssignmentExamAndStatus(): void
    {
        $calls = [];
        $service = $this->service($calls);
        self::assertSame('new-uuid', $service->create('guardian', self::UUID, [
            'subjectId' => self::UUID, 'studentId' => self::UUID,
            'kind' => 'assignment', 'title' => '  Fracciones  ', 'dueDate' => '2027-02-28',
        ]));
        self::assertSame('Fracciones', $calls[0][3]['title']);
        self::assertSame('new-uuid', $service->create('guardian', self::UUID, [
            'subjectId' => self::UUID, 'studentId' => self::UUID,
            'kind' => 'exam', 'title' => 'Examen de repaso', 'dueDate' => '2027-03-01',
        ]));
        self::assertTrue($service->changeStatus('guardian', self::UUID, self::UUID, ['status' => 'completed']));
        self::assertTrue($service->changeStatus('guardian', self::UUID, self::UUID, ['status' => 'pending']));
        self::assertCount(4, $calls);
    }

    public function testOptionalTopicIsForwardedOrNormalisedToNull(): void
    {
        $calls = [];
        $service = $this->service($calls);
        $base = ['subjectId' => self::UUID, 'studentId' => self::UUID,
            'kind' => 'assignment', 'title' => 'Fracciones', 'dueDate' => '2027-02-28'];
        $service->create('guardian', self::UUID, $base);
        $service->create('guardian', self::UUID, $base + ['topicId' => null]);
        $service->create('guardian', self::UUID, $base + ['topicId' => self::UUID]);
        self::assertSame([null, null, self::UUID], array_map(
            static fn (array $call): ?string => $call[3]['topicId'], $calls,
        ));
    }

    #[DataProvider('invalidCreation')]
    public function testRejectsInvalidCreation(array $payload): void
    {
        $calls = [];
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->service($calls)->create('guardian', self::UUID, $payload);
        } finally {
            self::assertSame([], $calls);
        }
    }

    public static function invalidCreation(): iterable
    {
        $base = ['subjectId' => self::UUID, 'studentId' => self::UUID,
            'kind' => 'assignment', 'title' => 'Fracciones', 'dueDate' => '2027-02-28'];
        yield 'missing title' => [array_diff_key($base, ['title' => true])];
        yield 'extra guardian role' => [$base + ['role' => 'guardian']];
        yield 'bad subject' => [array_replace($base, ['subjectId' => 'bad'])];
        yield 'bad student' => [array_replace($base, ['studentId' => 'bad'])];
        yield 'bad kind' => [array_replace($base, ['kind' => 'grade'])];
        yield 'title with html' => [array_replace($base, ['title' => '<script>'])];
        yield 'title with newline' => [array_replace($base, ['title' => "Bad\nTitle"])];
        yield 'empty title' => [array_replace($base, ['title' => ''])];
        yield 'long title' => [array_replace($base, ['title' => str_repeat('A', 101)])];
        yield 'bad date' => [array_replace($base, ['dueDate' => '2027-02-30'])];
        yield 'wrong date format' => [array_replace($base, ['dueDate' => '02/28/2027'])];
        yield 'date outside range' => [array_replace($base, ['dueDate' => '2101-01-01'])];
        yield 'bad topic' => [$base + ['topicId' => 'bad']];
        yield 'topic as number' => [$base + ['topicId' => 7]];
        yield 'topic before subject' => [['topicId' => self::UUID] + $base];
    }

    #[DataProvider('invalidStatus')]
    public function testRejectsInvalidStatus(array $payload): void
    {
        $calls = [];
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->service($calls)->changeStatus('guardian', self::UUID, self::UUID, $payload);
        } finally {
            self::assertSame([], $calls);
        }
    }

    public static function invalidStatus(): iterable
    {
        yield [['status' => 'done']];
        yield [['status' => 'completed', 'studentId' => self::UUID]];
        yield [['status' => 1]];
        yield [[]];
    }

    public function testEditForwardsOnlyValidatedTitleAndDateAndDeleteDelegates(): void
    {
        $calls = [];
        $service = $this->service($calls);
        self::assertTrue($service->edit('guardian', self::UUID, self::UUID, ['dueDate' => '2027-04-02']));
        self::assertTrue($service->edit('guardian', self::UUID, self::UUID,
            ['title' => '  Examen final ', 'dueDate' => '2028-02-29']));
        self::assertTrue($service->delete('guardian', self::UUID, self::UUID));
        self::assertSame([
            ['update', 'guardian', self::UUID, self::UUID, ['dueDate' => '2027-04-02']],
            ['update', 'guardian', self::UUID, self::UUID, ['title' => 'Examen final', 'dueDate' => '2028-02-29']],
            ['delete', 'guardian', self::UUID, self::UUID],
        ], $calls);
    }

    #[DataProvider('invalidEdit')]
    public function testRejectsInvalidEdit(string $activityId, array $payload): void
    {
        $calls = [];
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->service($calls)->edit('guardian', self::UUID, $activityId, $payload);
        } finally {
            self::assertSame([], $calls);
        }
    }

    public static function invalidEdit(): iterable
    {
        yield 'empty' => [self::UUID, []];
        yield 'bad activity id' => ['bad', ['title' => 'Repaso']];
        yield 'kind cannot change' => [self::UUID, ['kind' => 'exam']];
        yield 'student cannot change' => [self::UUID, ['title' => 'Repaso', 'studentId' => self::UUID]];
        yield 'status mixed with edit' => [self::UUID, ['title' => 'Repaso', 'status' => 'completed']];
        yield 'title with html' => [self::UUID, ['title' => '<b>x</b>']];
        yield 'blank title' => [self::UUID, ['title' => '   ']];
        yield 'title as number' => [self::UUID, ['title' => 7]];
        yield 'impossible date' => [self::UUID, ['dueDate' => '2027-02-30']];
        yield 'date as null' => [self::UUID, ['dueDate' => null]];
    }

    public function testDeleteRejectsMalformedId(): void
    {
        $calls = [];
        $this->expectException(InvalidArgumentException::class);
        $this->service($calls)->delete('guardian', self::UUID, 'bad');
    }
}
