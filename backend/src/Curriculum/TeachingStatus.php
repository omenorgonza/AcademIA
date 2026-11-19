<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

enum TeachingStatus: string
{
    case NotTaught = 'not_taught';
    case InProgress = 'in_progress';
    case Completed = 'completed';
}
