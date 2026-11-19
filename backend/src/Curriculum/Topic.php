<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

use InvalidArgumentException;

final readonly class Topic
{
    public function __construct(
        public string $id,
        public string $subjectId,
        public TeachingStatus $status,
        public bool $cumulative = false,
    ) {
        if (trim($id) === '' || trim($subjectId) === '') {
            throw new InvalidArgumentException('Topic and subject identifiers are required.');
        }
    }
}
