<?php

declare(strict_types=1);

namespace AcademIA\Tutoring;

/**
 * No network or LLM. Educational samples are fixed and reviewed.
 * Future remote providers must be separately audited and explicitly enabled.
 */
final readonly class OfflineDemoTutorProvider implements TutorProvider
{
    public function explain(string $topic, string $level): array
    {
        $samples = [
            'fractions' => [
                'primary' => ['Una fracción representa partes iguales de un total.', 'Si divides una pizza en 4 partes y tomas 2, ¿qué fracción tienes?', 'Cuenta las partes tomadas y las partes totales.'],
                'secondary' => ['Para sumar fracciones con distinto denominador, busca primero un denominador común.', 'Calcula 1/2 + 1/3 y simplifica.', 'El mínimo común múltiplo de 2 y 3 es 6.'],
            ],
            'equations' => [
                'primary' => ['Una igualdad tiene el mismo valor en ambos lados.', 'Encuentra el número que falta: 3 + ? = 8.', '¿Cuánto falta desde 3 hasta 8?'],
                'secondary' => ['Resolver una ecuación consiste en aislar la incógnita aplicando la misma operación a ambos lados.', 'Resuelve 3x + 5 = 20.', 'Resta 5 a ambos lados y después divide entre 3.'],
            ],
            'reading' => [
                'primary' => ['Comprender un texto consiste en identificar qué sucede, quién participa y dónde ocurre.', 'Lee un cuento corto y explica quién es el protagonista.', 'Busca la persona o personaje alrededor del cual suceden los hechos.'],
                'secondary' => ['Al analizar un texto distingue los hechos que afirma de las opiniones que expresa.', 'Escribe un ejemplo de hecho y otro de opinión sobre una historia inventada.', 'Un hecho puede comprobarse; una opinión expresa una valoración.'],
            ],
        ];

        [$explanation, $exercise, $hint] = $samples[$topic][$level];

        return [
            'explanation' => $explanation,
            'exercise' => $exercise,
            'hint' => $hint,
            'model' => 'offline-demo-v1',
        ];
    }
}
