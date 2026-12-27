<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final readonly class AuthenticatedUserController
{
    public function __construct(private Security $security)
    {
    }

    public function __invoke(): JsonResponse
    {
        $user = $this->security->getUser();

        if (!$user instanceof DatabaseUser) {
            return new JsonResponse(['error' => 'unauthorized'], 401);
        }

        return new JsonResponse([
            'authenticated' => true,
            'userId' => $user->getUserIdentifier(),
            'studentAccess' => in_array('ROLE_STUDENT', $user->getRoles(), true),
        ]);
    }
}
