<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Infrastructure\Security\DatabaseUser;
use AcademIA\Progress\ProgressService;
use AcademIA\Progress\ReviewLimitReached;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/** SPEC-030: progress for the student or a guardian of the family; only that guardian reviews corrections. */
#[AsController]
final readonly class ProgressController
{
    public const CSRF = 'academia.progress_csrf';
    private const MAX_BODY = 8192;

    public function __construct(private Security $security, private ProgressService $progress)
    {
    }

    public function __invoke(
        Request $request,
        string $view,
        ?string $familyId = null,
        ?string $studentId = null,
        ?string $exerciseId = null,
    ): JsonResponse {
        $headers = ['Cache-Control' => 'private, no-store'];
        $fail = static fn (int $code, string $error): JsonResponse => new JsonResponse(['error' => $error], $code, $headers);
        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser || !StudentAccessController::syntheticPilotEnabled()) {
            return $fail(404, 'not_found');
        }
        $student = in_array('ROLE_STUDENT', $user->getRoles(), true);
        $userId = $user->getUserIdentifier();

        if ($view === 'student') {
            $summary = $student ? $this->progress->forStudent($userId) : null;

            return $summary === null ? $fail(404, 'not_found') : new JsonResponse($summary, 200, $headers);
        }
        if ($student || $familyId === null || $studentId === null) {
            return $fail(404, 'not_found');
        }
        if ($view === 'guardian') {
            $summary = $this->progress->forGuardian($userId, $familyId, $studentId);

            return $summary === null ? $fail(404, 'not_found') : new JsonResponse($summary, 200, $headers);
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
            $id = $this->progress->review($userId, $familyId, $studentId, (string) $exerciseId, $data);
        } catch (ReviewLimitReached $limit) {
            return $fail(409, $limit->getMessage());
        } catch (\JsonException|\InvalidArgumentException) {
            return $fail(400, 'invalid_payload');
        }
        if ($id === null) {
            return $fail(404, 'not_found');
        }
        $request->getSession()->remove(self::CSRF);

        return new JsonResponse(['id' => $id], 201, $headers);
    }
}
