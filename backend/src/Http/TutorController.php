<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Infrastructure\Security\DatabaseUser;
use AcademIA\Tutoring\TutorService;
use AcademIA\Tutoring\TutorQuotaExceeded;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final readonly class TutorController
{
    public function __construct(private Security $security, private TutorService $service)
    {
    }

    public function __invoke(Request $request, string $familyId): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $fail = static fn (int $code, string $error): JsonResponse =>
            new JsonResponse(['error' => $error], $code, $headers);

        $actor = $this->security->getUser();
        if (!$actor instanceof DatabaseUser
            || !in_array(getenv('APP_ENV'), ['dev', 'test'], true)
            || getenv('ACADEMIA_ALLOW_SYNTHETIC_STUDENTS') !== 'yes') {
            return $fail(404, 'not_found');
        }

        $session = $request->getSession();
        $token = $session->get('academia.tutor_csrf');
        $provided = $request->headers->get('X-Academia-CSRF', '');
        if (!is_string($token) || strlen($token) !== 64
            || !is_string($provided) || !hash_equals($token, $provided)) {
            return $fail(403, 'forbidden');
        }

        if (!str_starts_with((string) $request->headers->get('Content-Type'), 'application/json')
            || strlen($request->getContent()) > 200) {
            return $fail(415, 'unsupported_media_type');
        }

        try {
            $body = json_decode($request->getContent(), true, 4, JSON_THROW_ON_ERROR);
            if (!is_array($body) || array_is_list($body)) {
                return $fail(400, 'invalid_payload');
            }
            $answer = $this->service->explain($actor->getUserIdentifier(), $familyId, $body);
        } catch (TutorQuotaExceeded) {
            return $fail(429, 'daily_quota_exceeded');
        } catch (\JsonException|\InvalidArgumentException) {
            return $fail(400, 'invalid_payload');
        }

        if ($answer === null) {
            return $fail(404, 'not_found');
        }

        $session->remove('academia.tutor_csrf');
        return new JsonResponse(['answer' => $answer], 200, $headers);
    }
}
