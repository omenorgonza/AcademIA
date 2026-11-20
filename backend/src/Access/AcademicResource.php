<?php

declare(strict_types=1);

namespace AcademIA\Access;

use InvalidArgumentException;

final readonly class AcademicResource
{
    public function __construct(
        public string $id,
        public string $familyId,
        public string $studentId,
    ) {
        if (trim($id) === '' || trim($familyId) === '' || trim($studentId) === '') {
            throw new InvalidArgumentException('Resource, family and student identifiers are required.');
        }
    }
}
