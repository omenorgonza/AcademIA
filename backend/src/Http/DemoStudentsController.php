<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Access\DemoStudentService;
use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final readonly class DemoStudentsController
{
    public function __construct(private Security $security, private DemoStudentService $service)
    {
    }

    public function __invoke(Request $request, string $familyId, ?string $studentId = null): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $denied = static fn (int $code): JsonResponse => new JsonResponse(
            ['error' => $code === 404 ? 'not_found' : 'forbidden'], $code, $headers,
        );
        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser || getenv('APP_ENV') === 'prod'
            || !in_array(getenv('APP_ENV'), ['dev', 'test'], true)
            || getenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS') !== 'yes') {
            return $denied(404);
        }

        $actorId = $user->getUserIdentifier();

        if ($request->isMethod('GET')) {
            $students = $this->service->list($actorId, $familyId);
            return $students === null ? $denied(404)
                : new JsonResponse(['students' => $students], 200, $headers);
        }

        // Every mutation has a dedicated session CSRF token.
        $session = $request->getSession();
        $expected = $session->get('academia.demo_student_csrf');
        $provided = $request->headers->get('X-Academia-CSRF', '');
        if (!is_string($expected) || !is_string($provided) || strlen($expected) !== 64
            || !hash_equals($expected, $provided)) {
            return $denied(403);
        }

        if ($request->isMethod('DELETE')) {
            if ($studentId === null) {
                return $denied(404);
            }
            $result = $this->service->remove($actorId, $familyId, $studentId);
            if ($result === null) {
                return $denied(404);
            }
            if (!$result) {
                return new JsonResponse(['error' => 'resource_conflict'], 409, $headers);
            }
            $session->remove('academia.demo_student_csrf');
            return new JsonResponse(['deleted' => true], 200, $headers);
        }

        if (!str_starts_with((string) $request->headers->get('Content-Type'), 'application/json')) {
            return new JsonResponse(['error' => 'unsupported_media_type'], 415, $headers);
        }

        try {
            $data = json_decode($request->getContent(), true, 8, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }
        if (!is_array($data) || array_keys($data) !== ['alias', 'acknowledged']
            || !is_string($data['alias']) || ($data['acknowledged'] ?? null) !== true) {
            return new JsonResponse(['error' => 'invalid_payload'], 400, $headers);
        }

        try {
            $newId = $this->service->create($actorId, $familyId, $data['alias']);
        } catch (\InvalidArgumentException) {
            return new JsonResponse(['error' => 'invalid_alias'], 400, $headers);
        }

        if ($newId === null) {
            return $denied(404);
        }

        $session->remove('academia.demo_student_csrf');
        return new JsonResponse(['studentId' => $newId], 201, $headers);
    }
}
