<?php

declare(strict_types=1);

namespace AcademIA\Access;

enum FamilyRole: string
{
    case Guardian = 'guardian';
    case Student = 'student';
}
