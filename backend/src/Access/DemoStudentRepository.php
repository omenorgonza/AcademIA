<?php

declare(strict_types=1);

namespace AcademIA\Access;

interface DemoStudentRepository
{
    /** @return list<array{studentId:string,alias:string}>|null null means forbidden/inaccessible family */
    public function listForGuardian(string $actorId, string $familyId): ?array;

    /** @return string|null new profile ID; null if not authorized */
    public function createForGuardian(string $actorId, string $familyId, string $alias): ?string;

    /** @return bool|null true deleted, false conflict, null inaccessible */
    public function removeForGuardian(string $actorId, string $familyId, string $studentId): ?bool;
}
