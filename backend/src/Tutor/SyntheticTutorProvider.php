<?php

declare(strict_types=1);

namespace AcademIA\Tutor;

/** Deterministic development adapter: no model, network or external data transfer. */
final readonly class SyntheticTutorProvider implements TutorProvider
{
    public function generate(string $instruction, int $maxOutputTokens, int $timeoutSeconds): string
    {
        return 'Ejemplo de demostración: explica tu razonamiento paso a paso y comprueba el resultado con otra estrategia.';
    }
}
