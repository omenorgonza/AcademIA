<?php

declare(strict_types=1);

namespace AcademIA\Privacy;

/** SPEC-032: everything stored about one demo student, for an active guardian of its family. NULL: forbidden. */
interface StudentDataRepository
{
    /** @return array<string,mixed>|null decrypted export of that student only */
    public function exportForGuardian(string $actorId, string $familyId, string $studentId): ?array;

    /** @return bool|null true erased; false the alias confirmation does not match; null inaccessible */
    public function eraseForGuardian(string $actorId, string $familyId, string $studentId, string $alias): ?bool;
}
