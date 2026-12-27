<?php

declare(strict_types=1);

namespace AcademIA\Access;

/** Guardian-side lifecycle of one-time student access codes (synthetic Demo N only). */
interface StudentAccessRepository
{
    /** @return bool|null true issued; null when the guardian or the demo student is not accessible */
    public function issueCode(string $guardianId, string $familyId, string $studentId, string $codeHash): ?bool;

    /** @return bool|null true revoked; null when inaccessible */
    public function revoke(string $guardianId, string $familyId, string $studentId): ?bool;

    /** Consumes the code atomically and returns the new student account ID, or null. */
    public function redeem(string $codeHash): ?string;
}
