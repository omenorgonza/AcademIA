<?php

declare(strict_types=1);

namespace AcademIA\Tests\Access;

use AcademIA\Access\FamilyContext;
use AcademIA\Access\FamilyContextRepository;
use AcademIA\Access\FamilyRole;
use AcademIA\Access\ListMyFamilyContexts;
use PHPUnit\Framework\TestCase;

final class ListMyFamilyContextsTest extends TestCase
{
    public function testReturnsOnlyContextsFromRepositoryForServerActor(): void
    {
        $repository = new class implements FamilyContextRepository {
            public array $requestedActors = [];

            public function findActiveForActor(string $actorId): array
            {
                $this->requestedActors[] = $actorId;

                return [new FamilyContext('family-a', FamilyRole::Guardian)];
            }
        };

        $service = new ListMyFamilyContexts($repository);
        $contexts = $service->forAuthenticatedActor('actor-from-server');

        self::assertCount(1, $contexts);
        self::assertSame(FamilyRole::Guardian, $contexts[0]->role);
        self::assertSame(['actor-from-server'], $repository->requestedActors);
    }

    public function testRejectsEmptyActorWithoutAccessingStorage(): void
    {
        $repository = new class implements FamilyContextRepository {
            public function findActiveForActor(string $actorId): array
            {
                throw new \LogicException('Repository must not be called');
            }
        };

        self::assertSame([], (new ListMyFamilyContexts($repository))->forAuthenticatedActor('   '));
    }
}
