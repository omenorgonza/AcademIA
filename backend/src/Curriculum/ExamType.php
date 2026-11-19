<?php

declare(strict_types=1);

namespace AcademIA\Curriculum;

enum ExamType: string
{
    case Specific = 'specific';
    case Cumulative = 'cumulative';
}
