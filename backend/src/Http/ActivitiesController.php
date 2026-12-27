<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Activities\ActivityService;
use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final readonly class ActivitiesController
{
    public function __construct(private Security $security, private ActivityService $service)
    {
    }

    public function __invoke(Request $request, string $familyId, ?string $activityId = null): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $fail = static fn (int $status, string $message): JsonResponse =>
            new JsonResponse(['error' => $message], $status, $headers);

        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser
            || !in_array(getenv('APP_ENV'), ['dev', 'test'], true)
            || getenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS') !== 'yes') {
            return $fail(404, 'not_found');
        }
        $actorId = $user->getUserIdentifier();

        if ($request->isMethod('GET')) {
            $activities = $this->service->list($actorId, $familyId);
            return $activities === null ? $fail(404, 'not_found')
                : new JsonResponse(['activities' => $activities], 200, $headers);
        }

        $session = $request->getSession();
        $expected = $session->get('academia.activity_csrf');
        $provided = $request->headers->get('X-Academia-CSRF', '');
        if (!is_string($expected) || strlen($expected) !== 64
            || !is_string($provided) || !hash_equals($expected, $provided)) {
            return $fail(403, 'forbidden');
        }
        // SPEC-027: DELETE carries no body; the activity's encrypted note cascades with it.
        if ($request->isMethod('DELETE')) {
            $deleted = $activityId === null ? null : $this->service->delete($actorId, $familyId, $activityId);
            if ($deleted === null) {
                return $fail(404, 'not_found');
            }
            $session->remove('academia.activity_csrf');
            return new JsonResponse(['id' => $activityId], 200, $headers);
        }
        if (!str_starts_with((string) $request->headers->get('Content-Type'), 'application/json')) {
            return $fail(415, 'unsupported_media_type');
        }

        try {
            $data = json_decode($request->getContent(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }
        if (!is_array($data) || array_is_list($data)) {
            return $fail(400, 'invalid_payload');
        }

        try {
            if ($request->isMethod('PATCH')) {
                if ($activityId === null) {
                    return $fail(404, 'not_found');
                }

                // {"status": …} keeps SPEC-019's contract; anything else is a title/date edit (SPEC-027).
                $status = array_keys($data) === ['status'];
                $updated = $status ? $this->service->changeStatus($actorId, $familyId, $activityId, $data)
                    : $this->service->edit($actorId, $familyId, $activityId, $data);
                if ($updated === null) {
                    return $fail(404, 'not_found');
                }
                $session->remove('academia.activity_csrf');
                return new JsonResponse($status ? ['id' => $activityId, 'status' => $data['status']]
                    : ['id' => $activityId], 200, $headers);
            }

            $id = $this->service->create($actorId, $familyId, $data);
        } catch (\InvalidArgumentException) {
            return $fail(400, 'invalid_payload');
        }

        if ($id === null) {
            return $fail(404, 'not_found');
        }

        $session->remove('academia.activity_csrf');
        return new JsonResponse(['id' => $id], 201, $headers);
    }
}
