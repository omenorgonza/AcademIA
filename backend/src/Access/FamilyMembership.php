<?php

declare(strict_types=1);

namespace AcademIA\Access;

use InvalidArgumentException;

final readonly class FamilyMembership
{
    public function __construct(
        public string $familyId,
        public string $userId,
        public FamilyRole $role,
        public bool $active = true,
        public ?string $studentId = null,
    ) {
        if (trim($familyId) === '' || trim($userId) === '') {
            throw new InvalidArgumentException('Family and user identifiers are required.');
        }

        if ($role === FamilyRole::Student && ($studentId === null || trim($studentId) === '')) {
            throw new InvalidArgumentException('Student membership must identify its student profile.');
        }

        if ($role === FamilyRole::Guardian && $studentId !== null) {
            throw new InvalidArgumentException('Guardian membership cannot refer to a student profile.');
        }
    }
}
