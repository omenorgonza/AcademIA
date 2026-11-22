<?php

declare(strict_types=1);

namespace AcademIA\Http;

use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final class FamilyCreationTokenController
{
    public function __invoke(Request $request): JsonResponse
    {
        $session = $request->getSession();
        $token = $session->get('academia.family_creation_csrf');

        if (!is_string($token) || strlen($token) !== 64) {
            $token = bin2hex(random_bytes(32));
            $session->set('academia.family_creation_csrf', $token);
        }

        $response = new JsonResponse(['token' => $token]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
