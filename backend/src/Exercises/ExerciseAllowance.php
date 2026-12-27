<?php

declare(strict_types=1);

namespace AcademIA\Exercises;

/** Atomic per-student daily quota plus family budget reservation before any provider call. */
interface ExerciseAllowance
{
    public const GRANTED = 'granted';
    public const DENIED = 'denied';
    public const QUOTA = 'quota';
    public const BUDGET = 'budget';

    /** @param bool $newExercise true also consumes one unit of the student's daily exercise quota */
    public function reserve(string $studentUserId, bool $newExercise): string;
}
