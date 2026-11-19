<?php

declare(strict_types=1);

namespace AcademIA\Planning;

use DateTimeImmutable;
use InvalidArgumentException;

final readonly class Activity
{
    public function __construct(
        public string $id,
        public string $title,
        public ActivityKind $kind,
        public int $durationMinutes,
        public ?DateTimeImmutable $dueAt = null,
    ) {
        if ($id === '' || trim($title) === '' || $durationMinutes <= 0) {
            throw new InvalidArgumentException('Activity id, title and positive duration are required.');
        }
    }
}
