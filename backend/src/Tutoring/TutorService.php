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
        private TutorQuota $quota,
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

        if (!$this->quota->consume($actorId, $familyId)) {
            throw new TutorQuotaExceeded();
        }

        $result = $this->provider->explain($input['topic'], $input['level']);
        $expected = ['explanation', 'exercise', 'hint', 'model'];
        if (array_keys($result) !== $expected) {
            throw new \UnexpectedValueException('Unexpected provider output fields.');
        }

        foreach ($expected as $key) {
            if (!is_string($result[$key])
                || trim($result[$key]) === ''
                || mb_strlen($result[$key]) > 1000
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $result[$key]) === 1) {
                throw new \UnexpectedValueException('Invalid provider output.');
            }
        }

        // Provider labels are identifiers, not prose or user-controlled markup.
        if (!preg_match('/\A[a-z0-9][a-z0-9._-]{0,63}\z/D', $result['model'])) {
            throw new \UnexpectedValueException('Invalid provider identifier.');
        }

        return $result;
    }
}
