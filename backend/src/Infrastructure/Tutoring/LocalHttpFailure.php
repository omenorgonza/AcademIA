<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Tutoring;

use RuntimeException;

/** Transport or HTTP error. Messages never contain prompts or responses. */
class LocalHttpFailure extends RuntimeException
{
}
