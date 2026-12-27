<?php

declare(strict_types=1);

namespace AcademIA\Progress;

/** An exercise already has ProgressRepository::MAX_REVIEWS reviews. */
final class ReviewLimitReached extends \RuntimeException
{
}
