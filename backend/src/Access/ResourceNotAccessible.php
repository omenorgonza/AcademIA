<?php

declare(strict_types=1);

namespace AcademIA\Access;

use RuntimeException;

final class ResourceNotAccessible extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Resource not accessible.');
    }
}
