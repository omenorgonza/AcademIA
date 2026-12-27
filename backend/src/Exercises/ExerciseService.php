<?php

declare(strict_types=1);

namespace AcademIA\Exercises;

use InvalidArgumentException;
use UnexpectedValueException;

/** Formative practice: the tutor proposes, the student answers, feedback explains. Never a grade. */
final readonly class ExerciseService
{
    public const MAX_ANSWER = 1000;
    private const UUID = '/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D';
    private const CONTROL = '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/';

    public function __construct(
        private ExerciseRepository $repository,
        private ExerciseAllowance $allowance,
        private ExerciseProvider $provider,
    ) {
    }

    /** @return array{topics:list<array<string,string>>,exercises:list<array<string,mixed>>}|null */
    public function overview(string $studentUserId): ?array
    {
        $topics = $this->repository->practiceTopics($studentUserId);
        $exercises = $topics === null ? null : $this->repository->listForStudent($studentUserId);

        return $exercises === null ? null : ['topics' => $topics, 'exercises' => $exercises];
    }

    /** @param array<string,mixed> $input exactly {"topicId": uuid} @throws ExerciseLimitReached */
    public function propose(string $studentUserId, array $input): ?string
    {
        if (array_keys($input) !== ['topicId'] || !is_string($input['topicId'])
            || preg_match(self::UUID, strtolower($input['topicId'])) !== 1) {
            throw new InvalidArgumentException('Invalid exercise request.');
        }
        $topicId = strtolower($input['topicId']);
        // Taught, validated, active and enrolled; checked before spending quota.
        $topic = $this->repository->practiceTopic($studentUserId, $topicId);
        if ($topic === null || !$this->reserve($studentUserId, true)) {
            return null;
        }

        $proposal = $this->provider->propose($topic['name']);
        self::expectFields($proposal, ['prompt' => 600, 'hint' => 300, 'model' => 64]);

        // The repository re-checks eligibility inside its transaction.
        return $this->repository->saveProposal($studentUserId, $topicId, $proposal);
    }

    /** @param array<string,mixed> $input exactly {"answer": text} @throws ExerciseLimitReached */
    public function answer(string $studentUserId, string $exerciseId, array $input): ?bool
    {
        $exerciseId = strtolower($exerciseId);
        if (preg_match(self::UUID, $exerciseId) !== 1 || array_keys($input) !== ['answer']
            || !is_string($input['answer']) || !mb_check_encoding($input['answer'], 'UTF-8')) {
            throw new InvalidArgumentException('Invalid answer.');
        }
        $answer = trim($input['answer']);
        if ($answer === '' || mb_strlen($answer, 'UTF-8') > self::MAX_ANSWER || preg_match(self::CONTROL, $answer) === 1) {
            throw new InvalidArgumentException('Invalid answer.');
        }

        $exercise = $this->repository->pendingExercise($studentUserId, $exerciseId);
        if ($exercise === null || !$this->reserve($studentUserId, false)) {
            return null;
        }

        $review = $this->provider->review($exercise['topicName'], $exercise['prompt'], $answer);
        self::expectReview($review);

        return $this->repository->saveAnswer($studentUserId, $exerciseId, $answer, $review);
    }

    /** @return list<array<string,mixed>>|null */
    public function listForGuardian(string $actorId, string $familyId, string $studentId): ?array
    {
        if (preg_match(self::UUID, strtolower($familyId)) !== 1 || preg_match(self::UUID, strtolower($studentId)) !== 1) {
            return null;
        }

        return $this->repository->listForGuardian($actorId, strtolower($familyId), strtolower($studentId));
    }

    private function reserve(string $studentUserId, bool $newExercise): bool
    {
        $result = $this->allowance->reserve($studentUserId, $newExercise);

        return match ($result) {
            ExerciseAllowance::GRANTED => true,
            ExerciseAllowance::QUOTA => throw new ExerciseLimitReached('daily_quota_exceeded'),
            ExerciseAllowance::BUDGET => throw new ExerciseLimitReached('budget_exhausted'),
            default => false,
        };
    }

    /** @param array<string,int> $limits field => max length; extra or missing fields are rejected */
    private static function expectFields(array $data, array $limits): void
    {
        if (array_keys($data) !== array_keys($limits)) {
            throw new UnexpectedValueException('Unexpected provider output fields.');
        }
        foreach ($limits as $key => $max) {
            $value = $data[$key];
            if (!is_string($value) || trim($value) === '' || mb_strlen($value, 'UTF-8') > $max
                || preg_match(self::CONTROL, $value) === 1) {
                throw new UnexpectedValueException('Invalid provider output.');
            }
        }
        if (preg_match('/\A[a-z0-9][a-z0-9._-]{0,63}\z/D', $data['model']) !== 1) {
            throw new UnexpectedValueException('Invalid provider identifier.');
        }
    }

    /** Strict shape: no score, grade or free-form extras can reach storage or the student. */
    private static function expectReview(array $review): void
    {
        if (array_keys($review) !== ['criteria', 'nextStep', 'model'] || !is_array($review['criteria'])
            || !array_is_list($review['criteria']) || $review['criteria'] === [] || count($review['criteria']) > 5) {
            throw new UnexpectedValueException('Unexpected provider review.');
        }
        foreach ($review['criteria'] as $item) {
            if (!is_array($item) || array_keys($item) !== ['criterion', 'met', 'explanation']
                || !is_string($item['criterion']) || preg_match('/\A[a-z_]{1,32}\z/D', $item['criterion']) !== 1
                || !is_bool($item['met'])) {
                throw new UnexpectedValueException('Unexpected provider review.');
            }
            self::expectFields(['explanation' => $item['explanation'], 'model' => $review['model']],
                ['explanation' => 300, 'model' => 64]);
        }
        self::expectFields(['nextStep' => $review['nextStep'], 'model' => $review['model']], ['nextStep' => 300, 'model' => 64]);
    }
}
