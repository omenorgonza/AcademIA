<?php

declare(strict_types=1);

namespace AcademIA\Tests\Curriculum;

use AcademIA\Curriculum\CurriculumRepository;
use AcademIA\Curriculum\CurriculumService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CurriculumServiceTest extends TestCase
{
    private const ID = '00000000-0000-4000-8000-000000000713';

    public function testDelegatesValidatedCourseSubjectTopicAndEnrollment(): void
    {
        $calls = [];
        $repository = new class($calls) implements CurriculumRepository {
            public function __construct(private array &$calls) {}
            public function snapshot(string $actorId, string $familyId): ?array
            {
                return ['courses' => [], 'subjects' => [], 'topics' => [], 'enrollments' => []];
            }
            public function create(string $actorId, string $familyId, string $kind, array $data): ?string
            {
                $this->calls[] = [$actorId, $familyId, $kind, $data];
                return 'result-id';
            }
        };
        $service = new CurriculumService($repository);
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

    #[DataProvider('invalidPayloads')]
    public function testRejectsMalformedInputs(string $kind, array $input): void
    {
        $repository = new class implements CurriculumRepository {
            public function snapshot(string $actorId, string $familyId): ?array { return null; }
            public function create(string $actorId, string $familyId, string $kind, array $data): ?string
            {
                throw new \LogicException('Repository must not be invoked');
            }
        };
        $this->expectException(InvalidArgumentException::class);
        (new CurriculumService($repository))->create('actor', self::ID, $kind, $input);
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
}
