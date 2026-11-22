<?php

declare(strict_types=1);

namespace AcademIA\Tests\Access;

use AcademIA\Access\CreateGuardianFamily;
use AcademIA\Access\FamilyCreationRepository;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class CreateGuardianFamilyTest extends TestCase
{
    public function testCreatesFamilyForVerifiedGuardian(): void
    {
        $repository = new class implements FamilyCreationRepository {
            public array $created = [];

            public function actorIsGuardian(string $actorId): bool
            {
                return $actorId === 'guardian';
            }

            public function createWithGuardian(string $actorId, string $alias): string
            {
                $this->created[] = [$actorId, $alias];

                return 'family-id';
            }
        };

        $service = new CreateGuardianFamily($repository);
        self::assertSame('family-id', $service->create('guardian', '  Hogar de prueba  '));
        self::assertSame([['guardian', 'Hogar de prueba']], $repository->created);
        self::assertNull($service->create('student', 'Otra familia'));
        self::assertNull($service->create(' ', 'Otra familia'));
        self::assertCount(1, $repository->created);
    }

    #[DataProvider('invalidAliasProvider')]
    public function testRejectsInvalidAlias(string $alias): void
    {
        $repository = new class implements FamilyCreationRepository {
            public function actorIsGuardian(string $actorId): bool
            {
                return true;
            }

            public function createWithGuardian(string $actorId, string $alias): string
            {
                throw new \LogicException('must not persist');
            }
        };

        $this->expectException(InvalidArgumentException::class);
        (new CreateGuardianFamily($repository))->create('guardian', $alias);
    }

    public static function invalidAliasProvider(): iterable
    {
        yield [''];
        yield ['<script>alert(1)</script>'];
        yield [str_repeat('A', 81)];
        yield ["New\nLine"];
        yield ['José'];
    }
}
