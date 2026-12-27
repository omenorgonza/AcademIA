<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Access\StudentAccessService;
use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/** Guardian activates (POST) or revokes (DELETE) the code-only session of a Demo N student. */
#[AsController]
final readonly class StudentAccessController
{
    private const CSRF = 'academia.student_access_csrf';

    public function __construct(private Security $security, private StudentAccessService $access)
    {
    }

    public function __invoke(Request $request, string $familyId, string $studentId): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $fail = static fn (int $code, string $error): JsonResponse => new JsonResponse(['error' => $error], $code, $headers);
        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser || !self::syntheticPilotEnabled()) {
            return $fail(404, 'not_found');
        }
        if (!SessionCsrfTokenController::valid($request, self::CSRF)) {
            return $fail(403, 'forbidden');
        }

        $guardianId = $user->getUserIdentifier();
        if ($request->isMethod('DELETE')) {
            if ($this->access->revoke($guardianId, $familyId, $studentId) === null) {
                return $fail(404, 'not_found');
            }
            $request->getSession()->remove(self::CSRF);

            return new JsonResponse(['revoked' => true], 200, $headers);
        }

        $code = $this->access->issue($guardianId, $familyId, $studentId);
        if ($code === null) {
            return $fail(404, 'not_found');
        }
        $request->getSession()->remove(self::CSRF);

        return new JsonResponse(
            ['code' => $code, 'expiresInMinutes' => StudentAccessService::CODE_TTL_MINUTES], 201, $headers,
        );
    }

    public static function syntheticPilotEnabled(): bool
    {
        return in_array(getenv('APP_ENV'), ['dev', 'test'], true)
            && getenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS') === 'yes';
    }
}
