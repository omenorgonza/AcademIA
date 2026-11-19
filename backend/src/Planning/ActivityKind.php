<?php

declare(strict_types=1);

namespace AcademIA\Planning;

enum ActivityKind: string
{
    case Assignment = 'assignment';
    case ExamPreparation = 'exam_preparation';
    case Reinforcement = 'reinforcement';
    case Review = 'review';

    public function priority(): int
    {
        return match ($this) {
            self::Assignment => 0,
            self::ExamPreparation => 1,
            self::Reinforcement => 2,
            self::Review => 3,
        };
    }
}
