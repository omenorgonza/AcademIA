<?php

declare(strict_types=1);

namespace AcademIA\Tutoring;

/**
 * Completes a half-open provider probe using the exact lease that was granted.
 * Replays, stale responses and mismatched providers must not mutate circuit state.
 * An outcome after the signal deadline is rejected: the silent probe already counts as failed.
 * No remote transport is enabled by this port.
 */
interface TutorProviderProbeOutcome
{
    public function resolve(string $providerKey, string $leaseId, bool $success): bool;
}
