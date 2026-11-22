<?php

declare(strict_types=1);

namespace AcademIA\Access;

use InvalidArgumentException;

final readonly class CreateGuardianFamily
{
    public function __construct(private FamilyCreationRepository $repository)
    {
    }

    public function create(string $actorId, string $alias): ?string
    {
        if (trim($actorId) === '' || !$this->repository->actorIsGuardian($actorId)) {
            return null;
        }

        $alias = trim($alias);
        if (strlen($alias) < 1 || strlen($alias) > 80
            || preg_match('/^[A-Za-z0-9 _-]+$/D', $alias) !== 1) {
            throw new InvalidArgumentException('Invalid family alias.');
        }

        return $this->repository->createWithGuardian($actorId, $alias);
    }
}
