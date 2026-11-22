<?php

declare(strict_types=1);

namespace AcademIA\Tests\Access;

use AcademIA\Access\DemoStudentRepository;
use AcademIA\Access\DemoStudentService;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DemoStudentServiceTest extends TestCase
{
    private function service(array &$calls): DemoStudentService
    {
        $repository = new class($calls) implements DemoStudentRepository {
            public function __construct(private array &$calls)
            {
            }

            public function listForGuardian(string $actorId, string $familyId): ?array
            {
                $this->calls[] = ['list', $actorId, $familyId];
                return [['studentId' => 'fake-id', 'alias' => 'Demo 5']];
            }

            public function createForGuardian(string $actorId, string $familyId, string $alias): ?string
            {
                $this->calls[] = ['create', $actorId, $familyId, $alias];
                return 'fake-id';
            }

            public function removeForGuardian(string $actorId, string $familyId, string $studentId): ?bool
            {
                $this->calls[] = ['remove', $actorId, $familyId, $studentId];
                return true;
            }
        };

        return new DemoStudentService($repository);
    }

    public function testDelegatesSyntheticLifecycleToPort(): void
    {
        $calls = [];
        $service = $this->service($calls);
        self::assertSame('fake-id', $service->create('guardian', 'family', 'Demo 5'));
        self::assertSame([['studentId' => 'fake-id', 'alias' => 'Demo 5']], $service->list('guardian', 'family'));
        self::assertTrue($service->remove('guardian', 'family', 'fake-id'));
        self::assertSame([
            ['create', 'guardian', 'family', 'Demo 5'],
            ['list', 'guardian', 'family'],
            ['remove', 'guardian', 'family', 'fake-id'],
        ], $calls);
    }

    #[DataProvider('invalidAliases')]
    public function testRejectsPersonalNamesAndMalformedAliases(string $alias): void
    {
        $calls = [];
        $service = $this->service($calls);
        $this->expectException(InvalidArgumentException::class);
        try {
            $service->create('guardian', 'family', $alias);
        } finally {
            self::assertSame([], $calls);
        }
    }

    public static function invalidAliases(): iterable
    {
        yield ['Child Name'];
        yield ['Demo 0'];
        yield ['Demo 1000'];
        yield ['Demo 01'];
        yield ['<script>alert(1)</script>'];
        yield ['Demo 4\n'];
        yield [''];
        yield ['Alumno Juan'];
    }
}
