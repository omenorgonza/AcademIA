<?php

declare(strict_types=1);

namespace AcademIA\Tutoring;

/**
 * Completes a half-open provider probe using the exact lease that was granted.
 * Replays, stale responses and mismatched providers must not mutate circuit state.
 * No remote transport is enabled by this port.
 */
interface TutorProviderProbeOutcome
{
    public function resolve(string $providerKey, string $leaseId, bool $success): bool;
}
