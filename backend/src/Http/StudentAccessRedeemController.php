<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Access\StudentAccessService;
use AcademIA\Infrastructure\Security\DbalUserProvider;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

/** Public: exchanges a one-time code for a new student session (session ID is migrated). */
#[AsController]
final readonly class StudentAccessRedeemController
{
    public function __construct(
        private Security $security,
        private StudentAccessService $access,
        private DbalUserProvider $users,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $headers = ['Cache-Control' => 'private, no-store'];
        $fail = static fn (int $code, string $error): JsonResponse => new JsonResponse(['error' => $error], $code, $headers);
        if (!StudentAccessController::syntheticPilotEnabled()) {
            return $fail(404, 'not_found');
        }
        if ($this->security->getUser() !== null) {
            return $fail(409, 'already_authenticated');
        }
        // JSON-only body forces a CORS preflight, so other origins cannot submit it.
        if (preg_match('/^application\/json(?:\s*;|\s*$)/', strtolower((string) $request->headers->get('Content-Type'))) !== 1) {
            return $fail(415, 'unsupported_media_type');
        }
        $body = $request->getContent();
        try {
            $data = strlen($body) > 256 ? null : json_decode($body, true, 4, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $data = null;
        }
        if (!is_array($data) || array_keys($data) !== ['code'] || !is_string($data['code'])) {
            return $fail(400, 'invalid_payload');
        }

        try {
            $userId = $this->access->redeem($data['code']);
        } catch (\InvalidArgumentException) {
            return $fail(400, 'invalid_payload');
        }
        if ($userId === null) {
            // Same answer for unknown, used, expired or revoked codes.
            return $fail(401, 'invalid_code');
        }

        $this->security->login($this->users->loadUserByIdentifier($userId));

        return new JsonResponse(['authenticated' => true], 200, $headers);
    }
}
