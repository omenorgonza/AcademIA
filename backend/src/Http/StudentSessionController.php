<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Access\StudentSessionService;
use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/** Student API: family and student always come from the server-side account, never the request. */
#[AsController]
final readonly class StudentSessionController
{
    private const CSRF = 'academia.student_csrf';
    // SPEC-036: same bound as other mutations; the only valid body is {"status":"..."}.
    private const MAX_BODY = 1024;

    public function __construct(private Security $security, private StudentSessionService $service)
    {
    }

    public function __invoke(Request $request, string $view, ?string $activityId = null): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $fail = static fn (int $code, string $error): JsonResponse => new JsonResponse(['error' => $error], $code, $headers);
        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser || !in_array('ROLE_STUDENT', $user->getRoles(), true)
            || !StudentAccessController::syntheticPilotEnabled()) {
            return $fail(404, 'not_found');
        }
        $userId = $user->getUserIdentifier();

        if ($view === 'overview') {
            $overview = $this->service->overview($userId);

            return $overview === null ? $fail(404, 'not_found') : new JsonResponse($overview, 200, $headers);
        }

        if ($view === 'plan') {
            $week = $request->query->get('weekStart');
            if (!is_string($week) || count($request->query->all()) !== 1) {
                return $fail(400, 'invalid_query');
            }
            try {
                $plan = $this->service->weeklyPlan($userId, $week, 60);
            } catch (\InvalidArgumentException) {
                return $fail(400, 'invalid_query');
            }

            return $plan === null ? $fail(404, 'not_found') : new JsonResponse(['plan' => $plan], 200, $headers);
        }

        if (!SessionCsrfTokenController::valid($request, self::CSRF)) {
            return $fail(403, 'forbidden');
        }
        if (!str_starts_with((string) $request->headers->get('Content-Type'), 'application/json')
            || strlen($request->getContent()) > self::MAX_BODY) {
            return $fail(415, 'unsupported_media_type');
        }
        try {
            $data = json_decode($request->getContent(), true, 4, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }
        if (!is_array($data) || $activityId === null) {
            return $fail(400, 'invalid_payload');
        }

        try {
            $updated = $this->service->markAssignment($userId, $activityId, $data);
        } catch (\InvalidArgumentException) {
            return $fail(400, 'invalid_payload');
        }
        if ($updated === null) {
            return $fail(404, 'not_found');
        }
        $request->getSession()->remove(self::CSRF);

        return new JsonResponse(['id' => $activityId, 'status' => $data['status']], 200, $headers);
    }
}
