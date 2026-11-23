<?php

declare(strict_types=1);

namespace AcademIA\Tutor;

/**
 * Port for a replaceable model provider. Implementations MUST enforce transport
 * timeout and usage limits. Never pass personal data or a student identifier.
 */
interface TutorProvider
{
    public function generate(string $instruction, int $maxOutputTokens, int $timeoutSeconds): string;
}
