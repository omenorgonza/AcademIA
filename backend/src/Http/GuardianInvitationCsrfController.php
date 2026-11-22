<?php

declare(strict_types=1);

namespace AcademIA\Http;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final class GuardianInvitationCsrfController
{
    public function __invoke(Request $request): JsonResponse
    {
        $session = $request->getSession();
        $token = $session->get('academia.guardian_invitation_csrf');
        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $session->set('academia.guardian_invitation_csrf', $token);
        }

        return new JsonResponse(['token' => $token], 200, ['Cache-Control' => 'private, no-store']);
    }
}
