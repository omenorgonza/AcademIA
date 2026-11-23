<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Activities\ActivityService;
use AcademIA\Infrastructure\Security\DatabaseUser;
use AcademIA\Planning\WeeklyPlanner;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final readonly class WeeklyPlanController
{
    public function __construct(
        private Security $security,
        private ActivityService $activities,
        private WeeklyPlanner $planner,
    ) {
    }

    public function __invoke(Request $request, string $familyId): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $fail = static fn (int $code): JsonResponse =>
            new JsonResponse(['error' => $code === 400 ? 'invalid_query' : 'not_found'], $code, $headers);
        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser
            || !in_array(getenv('APP_ENV'), ['dev', 'test'], true)
            || getenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS') !== 'yes') {
            return $fail(404);
        }

        $studentId = $request->query->get('studentId');
        $week = $request->query->get('weekStart');
        $budget = $request->query->get('dailyMinutes', '60');
        if (!is_string($studentId)
            || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $studentId) !== 1
            || !is_string($week) || !is_string($budget)
            || preg_match('/^(?:[1-9][0-9]{0,2})$/D', $budget) !== 1
            || count($request->query->all()) !== 3) {
            return $fail(400);
        }

        $activities = $this->activities->list($user->getUserIdentifier(), $familyId);
        if ($activities === null) {
            return $fail(404);
        }

        // Only activity data already scoped to the authenticated guardian's family.
        $selected = array_values(array_filter(
            $activities,
            static fn (array $item): bool => strcasecmp((string) $item['studentId'], $studentId) === 0,
        ));

        try {
            $plan = $this->planner->plan($selected, $week, (int) $budget);
        } catch (\InvalidArgumentException) {
            return $fail(400);
        }

        return new JsonResponse(['plan' => $plan], 200, $headers);
    }
}
