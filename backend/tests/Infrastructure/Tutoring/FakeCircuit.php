<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Tutoring;

use AcademIA\Tutoring\TutorCircuitBreaker;

/** Mirrors DbalTutorCircuitBreaker: opens after three consecutive failures. */
final class FakeCircuit implements TutorCircuitBreaker
{
    public int $failures = 0;
    public int $successes = 0;
    private int $consecutive = 0;

    public function canAttempt(string $providerKey): bool
    {
        return $this->consecutive < 3;
    }

    public function reportFailure(string $providerKey): void
    {
        ++$this->failures;
        ++$this->consecutive;
    }

    public function reportSuccess(string $providerKey): void
    {
        ++$this->successes;
        $this->consecutive = 0;
    }
}
