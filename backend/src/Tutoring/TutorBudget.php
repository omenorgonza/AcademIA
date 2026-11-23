<?php

declare(strict_types=1);

namespace AcademIA\Tutoring;

/**
 * Reserve a worst-case token and euro-cent envelope before a potential remote call.
 * This does not calculate actual costs or activate any external provider.
 */
interface TutorBudget
{
    /**
     * @return bool False if actor is not an active guardian or budget is exhausted.
     */
    public function reserve(string $actorId, string $familyId, int $maxTokens, int $maxCents): bool;
}
