<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Exercises\ExerciseLimitReached;
use AcademIA\Exercises\ExerciseService;
use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/** SPEC-029: the student practises; only that student or a guardian of the family can read the result. */
#[AsController]
final readonly class ExerciseController
{
    private const CSRF = 'academia.student_csrf';
    private const MAX_BODY = 8192;

    public function __construct(private Security $security, private ExerciseService $exercises)
    {
    }

    public function __invoke(
        Request $request,
        string $view,
        ?string $exerciseId = null,
        ?string $familyId = null,
        ?string $studentId = null,
    ): JsonResponse {
        $headers = ['Cache-Control' => 'private, no-store'];
        $fail = static fn (int $code, string $error): JsonResponse => new JsonResponse(['error' => $error], $code, $headers);
        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser || !StudentAccessController::syntheticPilotEnabled()) {
            return $fail(404, 'not_found');
        }
        $student = in_array('ROLE_STUDENT', $user->getRoles(), true);
        $userId = $user->getUserIdentifier();

        if ($view === 'guardian') {
            $list = $student || $familyId === null || $studentId === null
                ? null : $this->exercises->listForGuardian($userId, $familyId, $studentId);

            return $list === null ? $fail(404, 'not_found') : new JsonResponse(['exercises' => $list], 200, $headers);
        }
        if (!$student) {
            return $fail(404, 'not_found');
        }
        if ($request->isMethod('GET')) {
            $overview = $this->exercises->overview($userId);

            return $overview === null ? $fail(404, 'not_found') : new JsonResponse($overview, 200, $headers);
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
            if (!is_array($data) || array_is_list($data)) {
                return $fail(400, 'invalid_payload');
            }
            $result = $view === 'answer' && $exerciseId !== null
                ? $this->exercises->answer($userId, $exerciseId, $data)
                : $this->exercises->propose($userId, $data);
        } catch (ExerciseLimitReached $limit) {
            return $fail(429, $limit->getMessage());
        } catch (\JsonException|\InvalidArgumentException) {
            return $fail(400, 'invalid_payload');
        }
        if ($result === null) {
            return $fail(404, 'not_found');
        }
        $request->getSession()->remove(self::CSRF);

        return is_string($result)
            ? new JsonResponse(['id' => $result], 201, $headers)
            : new JsonResponse(['id' => strtolower((string) $exerciseId)], 200, $headers);
    }
}
