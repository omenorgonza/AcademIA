<?php

declare(strict_types=1);

namespace AcademIA\Http;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/** Session CSRF token; the session key is fixed per route in routes.yaml, never by the client. */
#[AsController]
final class SessionCsrfTokenController
{
    public const KEYS = [
        'academia.student_access_csrf', 'academia.student_csrf', ProgressController::CSRF, StudentPrivacyController::CSRF,
    ];

    public function __invoke(Request $request, string $sessionKey): JsonResponse
    {
        if (!in_array($sessionKey, self::KEYS, true)) {
            return new JsonResponse(['error' => 'not_found'], 404);
        }

        $session = $request->getSession();
        $token = $session->get($sessionKey);
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $session->set($sessionKey, $token);
        }

        return new JsonResponse(['token' => $token], 200, ['Cache-Control' => 'private, no-store']);
    }

    /** Validates and consumes nothing; callers remove the token after a successful mutation. */
    public static function valid(Request $request, string $sessionKey): bool
    {
        $expected = $request->getSession()->get($sessionKey);
        $provided = $request->headers->get('X-Academia-CSRF', '');

        return is_string($expected) && strlen($expected) === 64
            && is_string($provided) && hash_equals($expected, $provided);
    }
}
