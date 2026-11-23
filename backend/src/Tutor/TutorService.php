<?php

declare(strict_types=1);

namespace AcademIA\Tutor;

use InvalidArgumentException;
use RuntimeException;

/**
 * Bounded synthetic-only tutor pilot. No free text and no personal information
 * may be provided by the caller; no provider credentials are required.
 */
final readonly class TutorService
{
    private const TOPICS = [
        'fractions' => 'fracciones',
        'linear_equations' => 'ecuaciones de primer grado',
        'reading_comprehension' => 'comprensión lectora',
    ];

    private const MODES = [
        'explain' => 'Explica el concepto con un ejemplo sencillo.',
        'practice' => 'Propón un ejercicio breve sin revelar de entrada la solución.',
    ];

    public function __construct(private TutorProvider $provider)
    {
    }

    /** @return array{topic:string,mode:string,answer:string,synthetic:bool} */
    public function respond(string $topic, string $mode, bool $synthetic, bool $enabled): array
    {
        if (!$synthetic || !$enabled) {
            throw new RuntimeException('Tutor disabled outside the synthetic pilot.');
        }
        if (!isset(self::TOPICS[$topic], self::MODES[$mode])) {
            throw new InvalidArgumentException('Unsupported topic or mode.');
        }

        // The instruction is assembled exclusively from server-owned constants.
        // No raw input, identifiers, transcripts or activity titles enter a provider.
        $instruction = 'Eres un tutor educativo. No solicites datos personales. '
            . 'No des consejos peligrosos. No evalúes ni asignes recompensas. '
            . 'Tema: '.self::TOPICS[$topic].'. '.self::MODES[$mode];

        $answer = trim($this->provider->generate($instruction, 256, 8));
        if ($answer === '' || mb_strlen($answer, 'UTF-8') > 1500
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $answer) === 1) {
            throw new RuntimeException('Provider returned an unsafe or invalid response.');
        }

        return ['topic' => $topic, 'mode' => $mode, 'answer' => $answer, 'synthetic' => true];
    }
}
