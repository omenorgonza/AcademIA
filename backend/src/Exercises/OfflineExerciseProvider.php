<?php

declare(strict_types=1);

namespace AcademIA\Exercises;

/**
 * No network or LLM: fixed, reviewed templates and transparent rules.
 * Feedback explains each criterion and never echoes the answer or assigns a grade.
 */
final readonly class OfflineExerciseProvider implements ExerciseProvider
{
    public const MODEL = 'offline-demo-v1';
    public const MIN_WORDS = 12;

    private const PROMPTS = [
        ['Explica con tus palabras la idea principal de «%s» y pon un ejemplo inventado.',
            'Empieza por la idea principal y después escribe «Por ejemplo, …».'],
        ['Imagina que se lo cuentas a un compañero: ¿qué es lo más importante de «%s»? Incluye un ejemplo.',
            'Piensa qué le dirías primero y qué ejemplo le ayudaría a entenderlo.'],
        ['Escribe dos o tres frases sobre «%s»: qué significa, para qué sirve y un ejemplo.',
            'Una frase por pregunta: significado, utilidad y ejemplo.'],
    ];

    public function propose(string $topicName): array
    {
        [$prompt, $hint] = self::PROMPTS[random_int(0, count(self::PROMPTS) - 1)];

        return ['prompt' => sprintf($prompt, $topicName), 'hint' => $hint, 'model' => self::MODEL];
    }

    public function review(string $topicName, string $prompt, string $answer): array
    {
        $text = mb_strtolower($answer, 'UTF-8');
        $words = preg_match_all('/[\p{L}\p{N}]+/u', $text);
        $example = preg_match('/\b(por ejemplo|ejemplo|como cuando|imagina)\b|\p{N}/u', $text) === 1;
        $related = self::mentionsTopic($topicName, $text);

        $criteria = [
            ['criterion' => 'desarrollo', 'met' => $words >= self::MIN_WORDS, 'explanation' => $words >= self::MIN_WORDS
                ? sprintf('Desarrollas la idea con %d palabras: se entiende tu razonamiento.', $words)
                : sprintf('Has escrito %d palabras. Explica por qué ocurre o cómo lo sabes (al menos %d).', $words, self::MIN_WORDS)],
            ['criterion' => 'ejemplo', 'met' => $example, 'explanation' => $example
                ? 'Incluyes un ejemplo o un dato concreto que ilustra la idea.'
                : 'Falta un ejemplo. Prueba a escribir una frase que empiece por «Por ejemplo, …».'],
            ['criterion' => 'tema', 'met' => $related, 'explanation' => $related
                ? sprintf('Relacionas tu respuesta con el tema «%s».', $topicName)
                : sprintf('No se ve la relación con «%s». Usa alguna palabra clave del tema.', $topicName)],
        ];
        $next = match (false) {
            $criteria[0]['met'] => 'Siguiente paso: amplía tu respuesta explicando el porqué.',
            $example => 'Siguiente paso: añade un ejemplo de tu vida diaria o inventado.',
            $related => 'Siguiente paso: vuelve a leer el enunciado y nombra la idea clave del tema.',
            default => 'Buen trabajo. Siguiente paso: explica la misma idea con un ejemplo diferente.',
        };

        return ['criteria' => $criteria, 'nextStep' => $next, 'model' => self::MODEL];
    }

    /** Compares 5-letter stems so «fracción» also matches «fracciones». */
    private static function mentionsTopic(string $topicName, string $text): bool
    {
        preg_match_all('/[\p{L}\p{N}]+/u', mb_strtolower($topicName, 'UTF-8'), $matches);
        $keywords = array_filter($matches[0], static fn (string $word): bool => mb_strlen($word) >= 4);
        foreach ($keywords === [] ? $matches[0] : $keywords as $word) {
            if (str_contains($text, mb_substr($word, 0, 5))) {
                return true;
            }
        }

        return false;
    }
}
