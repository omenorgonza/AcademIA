<?php

declare(strict_types=1);

namespace AcademIA\Access;

enum AccessAction: string
{
    case Read = 'read';
    case Manage = 'manage';
}
