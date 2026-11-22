<?php

declare(strict_types=1);

namespace AcademIA\Access;

use InvalidArgumentException;

final readonly class DemoStudentService
{
    public function __construct(private DemoStudentRepository $repository)
    {
    }

    /** @return list<array{studentId:string,alias:string}>|null */
    public function list(string $actorId, string $familyId): ?array
    {
        return $this->repository->listForGuardian($actorId, $familyId);
    }

    public function create(string $actorId, string $familyId, string $alias): ?string
    {
        // Only synthetic identifiers; never accept a child's actual name.
        if (preg_match('/^Demo [1-9][0-9]{0,2}$/D', $alias) !== 1) {
            throw new InvalidArgumentException('Only Demo N labels are permitted.');
        }

        return $this->repository->createForGuardian($actorId, $familyId, $alias);
    }

    public function remove(string $actorId, string $familyId, string $studentId): ?bool
    {
        return $this->repository->removeForGuardian($actorId, $familyId, $studentId);
    }
}
