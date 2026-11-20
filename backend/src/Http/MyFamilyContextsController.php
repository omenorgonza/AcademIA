<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Access\ListMyFamilyContexts;
use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;

#[AsController]
final readonly class MyFamilyContextsController
{
    public function __construct(
        private Security $security,
        private ListMyFamilyContexts $contexts,
    ) {
    }

    public function __invoke(): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser) {
            return new JsonResponse(['error' => 'unauthorized'], 401);
        }

        $families = array_map(
            static fn ($context): array => [
                'familyId' => $context->familyId,
                'role' => $context->role->value,
            ],
            $this->contexts->forAuthenticatedActor($user->getUserIdentifier()),
        );

        $response = new JsonResponse(['families' => $families]);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
