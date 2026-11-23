<?php

declare(strict_types=1);

namespace AcademIA\Tutoring;

/**
 * Advisory provider-wide fail-fast gate for future remote transports.
 * Every remote transport must separately enforce actual network timeouts.
 */
interface TutorCircuitBreaker
{
    public function canAttempt(string $providerKey): bool;

    public function reportFailure(string $providerKey): void;

    public function reportSuccess(string $providerKey): void;
}
