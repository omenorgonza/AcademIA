<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

use InvalidArgumentException;

final readonly class StudyMaterial
{
    public function __construct(
        public string $id,
        public string $topicId,
        public MaterialStatus $status,
    ) {
        if (trim($id) === '' || trim($topicId) === '') {
            throw new InvalidArgumentException('Material and topic identifiers are required.');
        }
    }
}
