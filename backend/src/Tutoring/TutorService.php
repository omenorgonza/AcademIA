<?php

declare(strict_types=1);

namespace AcademIA\Tutoring;

use AcademIA\Activities\ActivityService;
use InvalidArgumentException;

final readonly class TutorService
{
    public function __construct(
        private TutorProvider $provider,
        private ActivityService $activities,
    ) {
    }

    /** @return array{explanation:string,exercise:string,hint:string,model:string}|null */
    public function explain(string $actorId, string $familyId, array $input): ?array
    {
        // Closed vocabulary. Never forward unbounded prompts, names or PII.
        if (array_keys($input) !== ['topic', 'level']
            || !is_string($input['topic']) || !in_array($input['topic'], ['fractions', 'equations', 'reading'], true)
            || !is_string($input['level']) || !in_array($input['level'], ['primary', 'secondary'], true)) {
            throw new InvalidArgumentException('Invalid educational request.');
        }

        // Reuses the current family-scoped, active-guardian authorization boundary.
        if ($this->activities->list($actorId, $familyId) === null) {
            return null;
        }

        $result = $this->provider->explain($input['topic'], $input['level']);
        foreach (['explanation', 'exercise', 'hint', 'model'] as $key) {
            if (!isset($result[$key]) || !is_string($result[$key])
                || trim($result[$key]) === '' || mb_strlen($result[$key]) > 1000) {
                throw new \UnexpectedValueException('Invalid provider output.');
            }
        }

        return $result;
    }
}
