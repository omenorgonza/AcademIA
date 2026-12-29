<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Infrastructure\Security\DatabaseUser;
use AcademIA\Infrastructure\Security\LogoutCsrfGuard;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final readonly class AuthenticatedUserController
{
    public function __construct(private Security $security)
    {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->security->getUser();

        if (!$user instanceof DatabaseUser) {
            return new JsonResponse(['error' => 'unauthorized'], 401);
        }

        return new JsonResponse([
            'authenticated' => true,
            'userId' => $user->getUserIdentifier(),
            'studentAccess' => in_array('ROLE_STUDENT', $user->getRoles(), true),
            // SPEC-040: the client must echo it in X-Academia-CSRF to sign out.
            'logoutToken' => SessionCsrfTokenController::issue($request->getSession(), LogoutCsrfGuard::SESSION_KEY),
        ], 200, ['Cache-Control' => 'private, no-store']);
    }
}
