<?php

declare(strict_types=1);

namespace AcademIA\Http;

use AcademIA\Access\AccessAction;
use AcademIA\Access\ResourceAccessService;
use AcademIA\Access\ResourceNotAccessible;
use AcademIA\Infrastructure\Security\DatabaseUser;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Returns no minor's content or identifying resource metadata.
 * Authentication (Security) and family authorization (Access) remain separate.
 */
#[AsController]
final readonly class FamilyResourceAccessController
{
    public function __construct(
        private Security $security,
        private ResourceAccessService $access,
    ) {
    }

    public function __invoke(string $familyId, string $resourceId): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof DatabaseUser) {
            // The firewall protects this route. Preserve uniform error behavior.
            throw new NotFoundHttpException();
        }

        try {
            $this->access->assertAllowed(
                $user->getUserIdentifier(),
                $familyId,
                $resourceId,
                AccessAction::Read,
            );
        } catch (ResourceNotAccessible) {
            // Same response for missing, other-family and permission-denied.
            throw new NotFoundHttpException();
        }

        return new JsonResponse(['allowed' => true]);
    }
}
