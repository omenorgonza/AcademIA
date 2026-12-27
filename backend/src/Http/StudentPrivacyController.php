<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Infrastructure\Security\DatabaseUser;
use AcademIA\Privacy\StudentDataService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/** SPEC-032: a guardian of the family exports (GET) or erases (POST) all data of a demo student. */
#[AsController]
final readonly class StudentPrivacyController
{
    public const CSRF = 'academia.privacy_csrf';
    private const MAX_BODY = 1024;

    public function __construct(private Security $security, private StudentDataService $data)
    {
    }

    public function __invoke(Request $request, string $view, string $familyId, string $studentId): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $fail = static fn (int $code, string $error): JsonResponse => new JsonResponse(['error' => $error], $code, $headers);
        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser || in_array('ROLE_STUDENT', $user->getRoles(), true)
            || !StudentAccessController::syntheticPilotEnabled()) {
            return $fail(404, 'not_found');
        }
        $actorId = $user->getUserIdentifier();

        if ($view === 'export') {
            $export = $this->data->export($actorId, $familyId, $studentId);

            return $export === null ? $fail(404, 'not_found') : new JsonResponse($export, 200, $headers + [
                'Content-Disposition' => 'attachment; filename="academia-export-' . strtolower($studentId) . '.json"',
            ]);
        }

        if (!SessionCsrfTokenController::valid($request, self::CSRF)) {
            return $fail(403, 'forbidden');
        }
        if (!str_starts_with((string) $request->headers->get('Content-Type'), 'application/json')
            || strlen($request->getContent()) > self::MAX_BODY) {
            return $fail(415, 'unsupported_media_type');
        }
        try {
            $input = json_decode($request->getContent(), true, 2, JSON_THROW_ON_ERROR);
            if (!is_array($input)) {
                return $fail(400, 'invalid_payload');
            }
            $erased = $this->data->erase($actorId, $familyId, $studentId, $input);
        } catch (\JsonException|\InvalidArgumentException) {
            return $fail(400, 'invalid_payload');
        }
        if ($erased === null) {
            return $fail(404, 'not_found');
        }
        if (!$erased) {
            return $fail(409, 'confirmation_mismatch');
        }
        $request->getSession()->remove(self::CSRF);

        return new JsonResponse(['erased' => true], 200, $headers);
    }
}
