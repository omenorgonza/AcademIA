<?php

declare(strict_types=1);

namespace AcademIA\Tutoring;

/**
 * Internal-only accounting port. No external LLM calls or child data.
 * Only a newly accepted operation may be dispatched. Retries are denied.
 */
interface TutorUsageLedger
{
    /**
     * Reserve a worst-case per-operation envelope, atomically and once.
     * Returns false on invalid authorization, insufficient budget or duplicate id.
     */
    public function reserve(
        string $operationId,
        string $actorId,
        string $familyId,
        int $maxTokens,
        int $maxCents,
    ): bool;

    /**
     * Settle with verified measurements, releasing only the unused envelope.
     * Identical settlement retries succeed without writing twice.
     * Uncertain remote results MUST NOT be settled with guessed measurements.
     */
    public function settle(
        string $operationId,
        string $actorId,
        string $familyId,
        int $actualTokens,
        int $actualCents,
    ): bool;
}
