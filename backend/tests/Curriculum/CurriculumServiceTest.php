<?php

declare(strict_types=1);

namespace AcademIA\Tests\Curriculum;

use AcademIA\Curriculum\CurriculumHasDependencies;
use AcademIA\Curriculum\CurriculumRepository;
use AcademIA\Curriculum\CurriculumService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CurriculumServiceTest extends TestCase
{
    private const ID = '00000000-0000-4000-8000-000000000713';

    /** Recording fake; $deleteOutcome 'conflict' makes delete() throw like a used entry. */
    private static function recorder(array &$calls, string $deleteOutcome = 'ok'): CurriculumRepository
    {
        return new class($calls, $deleteOutcome) implements CurriculumRepository {
            public function __construct(private array &$calls, private string $deleteOutcome) {}
            public function snapshot(string $actorId, string $familyId): ?array
            {
                return ['courses' => [], 'subjects' => [], 'topics' => [], 'enrollments' => []];
            }
            public function create(string $actorId, string $familyId, string $kind, array $data): ?string
            {
                $this->calls[] = [$actorId, $familyId, $kind, $data];
                return 'result-id';
            }
            public function update(string $actorId, string $familyId, string $kind, string $id, array $change): ?bool
            {
                $this->calls[] = ['update', $kind, $id, $change];
                return true;
            }
            public function delete(string $actorId, string $familyId, string $kind, string $id): ?bool
            {
                $this->calls[] = ['delete', $kind, $id];
                if ($this->deleteOutcome === 'conflict') {
                    throw new CurriculumHasDependencies('in use');
                }
                return $this->deleteOutcome === 'ok' ? true : null;
            }
        };
    }

    private static function untouchable(): CurriculumRepository
    {
        return new class implements CurriculumRepository {
            public function snapshot(string $actorId, string $familyId): ?array { return null; }
            public function create(string $actorId, string $familyId, string $kind, array $data): ?string
            {
                throw new \LogicException('Repository must not be invoked');
            }
            public function update(string $actorId, string $familyId, string $kind, string $id, array $change): ?bool
            {
                throw new \LogicException('Repository must not be invoked');
            }
            public function delete(string $actorId, string $familyId, string $kind, string $id): ?bool
            {
                throw new \LogicException('Repository must not be invoked');
            }
        };
    }

    public function testDelegatesValidatedCourseSubjectTopicAndEnrollment(): void
    {
        $calls = [];
        $service = new CurriculumService(self::recorder($calls));
        self::assertSame('result-id', $service->create('actor', self::ID, 'course', ['name' => ' 2º ESO ']));
        self::assertSame('2º ESO', $calls[0][3]['name']);
        self::assertSame('result-id', $service->create('actor', self::ID, 'subject',
            ['courseId' => self::ID, 'name' => 'Matemáticas']));
        self::assertSame('result-id', $service->create('actor', self::ID, 'topic',
            ['subjectId' => self::ID, 'name' => 'Fracciones']));
        self::assertSame('result-id', $service->create('actor', self::ID, 'enrollment',
            ['subjectId' => self::ID, 'studentId' => self::ID]));
        self::assertCount(4, $calls);
        self::assertCount(4, $service->list('actor', self::ID) ?? []);
    }

    public function testRenamesArchivesRestoresAndDeletesEditableKinds(): void
    {
        $calls = [];
        $service = new CurriculumService(self::recorder($calls));
        self::assertTrue($service->update('actor', self::ID, 'topic', self::ID, ['name' => '  Fracciones II ']));
        self::assertTrue($service->update('actor', self::ID, 'subject', self::ID, ['archived' => true]));
        self::assertTrue($service->update('actor', self::ID, 'course', self::ID, ['archived' => false]));
        self::assertTrue($service->update('actor', self::ID, 'topic', self::ID, ['validated' => true]));
        self::assertTrue($service->delete('actor', self::ID, 'topic', self::ID));
        self::assertSame([
            ['update', 'topic', self::ID, ['name' => 'Fracciones II']],
            ['update', 'subject', self::ID, ['archived' => true]],
            ['update', 'course', self::ID, ['archived' => false]],
            ['update', 'topic', self::ID, ['validated' => true]],
            ['delete', 'topic', self::ID],
        ], $calls);
    }

    public function testDeletePropagatesDependencyConflictAndMissingEntry(): void
    {
        $calls = [];
        self::assertNull((new CurriculumService(self::recorder($calls, 'missing')))
            ->delete('actor', self::ID, 'course', self::ID));
        $this->expectException(CurriculumHasDependencies::class);
        (new CurriculumService(self::recorder($calls, 'conflict')))->delete('actor', self::ID, 'subject', self::ID);
    }

    #[DataProvider('invalidPayloads')]
    public function testRejectsMalformedInputs(string $kind, array $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CurriculumService(self::untouchable()))->create('actor', self::ID, $kind, $input);
    }

    #[DataProvider('invalidChanges')]
    public function testRejectsMalformedChanges(string $kind, string $id, array $input): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CurriculumService(self::untouchable()))->update('actor', self::ID, $kind, $id, $input);
    }

    public function testRejectsDeletingEnrollmentsOrMalformedIds(): void
    {
        $service = new CurriculumService(self::untouchable());
        foreach ([['enrollment', self::ID], ['admin', self::ID], ['topic', 'bad']] as [$kind, $id]) {
            try {
                $service->delete('actor', self::ID, $kind, $id);
                self::fail("$kind/$id must be rejected");
            } catch (InvalidArgumentException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public static function invalidPayloads(): iterable
    {
        yield ['course', []];
        yield ['course', ['name' => '<script>']];
        yield ['course', ['name' => "Foo\nBar"]];
        yield ['course', ['name' => str_repeat('A', 81)]];
        yield ['subject', ['courseId' => 'bad', 'name' => 'Test']];
        yield ['topic', ['subjectId' => self::ID, 'name' => '']];
        yield ['enrollment', ['subjectId' => self::ID, 'studentId' => 'bad']];
        yield ['enrollment', ['studentId' => self::ID, 'subjectId' => self::ID]];
        yield ['course', ['name' => 'Test', 'role' => 'guardian']];
        yield ['admin', ['name' => 'Test']];
    }

    public static function invalidChanges(): iterable
    {
        yield 'empty' => ['topic', self::ID, []];
        yield 'html name' => ['topic', self::ID, ['name' => '<b>x</b>']];
        yield 'blank name' => ['course', self::ID, ['name' => '   ']];
        yield 'archived as string' => ['subject', self::ID, ['archived' => 'true']];
        yield 'archived as int' => ['subject', self::ID, ['archived' => 1]];
        yield 'two changes' => ['topic', self::ID, ['name' => 'Ok', 'archived' => true]];
        yield 'reparent' => ['subject', self::ID, ['courseId' => self::ID]];
        yield 'mass assignment' => ['topic', self::ID, ['name' => 'Ok', 'familyId' => self::ID]];
        yield 'enrollment kind' => ['enrollment', self::ID, ['archived' => true]];
        yield 'bad id' => ['topic', 'not-a-uuid', ['archived' => true]];
        yield 'validated subject' => ['subject', self::ID, ['validated' => true]];
        yield 'validated as string' => ['topic', self::ID, ['validated' => 'yes']];
        yield 'validated plus archived' => ['topic', self::ID, ['validated' => true, 'archived' => false]];
    }
}
