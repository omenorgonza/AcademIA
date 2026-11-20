<?php

declare(strict_types=1);

namespace AcademIA\Access;

final readonly class ListMyFamilyContexts
{
    public function __construct(private FamilyContextRepository $repository)
    {
    }

    /** @return list<FamilyContext> */
    public function forAuthenticatedActor(string $actorId): array
    {
        if (trim($actorId) === '') {
            return [];
        }

        return $this->repository->findActiveForActor($actorId);
    }
}
