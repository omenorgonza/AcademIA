<?php

declare(strict_types=1);

namespace AcademIA\Access;

use RuntimeException;

/**
 * Resolve authorization using server-side membership and resource records.
 * The actor ID must be obtained from verified server authentication, never from a request body.
 */
final readonly class ResourceAccessService
{
    public function __construct(
        private FamilyMembershipRepository $memberships,
        private AcademicResourceRepository $resources,
        private FamilyAccessPolicy $policy,
    ) {
    }

    /**
     * Fail closed: deliberately return the same error for absent and unauthorized resources.
     */
    public function assertAllowed(
        string $actorId,
        string $familyId,
        string $resourceId,
        AccessAction $action,
    ): AcademicResource {
        if (trim($actorId) === '' || trim($familyId) === '' || trim($resourceId) === '') {
            throw new ResourceNotAccessible();
        }

        $membership = $this->memberships->findActive($actorId, $familyId);
        if ($membership === null) {
            throw new ResourceNotAccessible();
        }

        $resource = $this->resources->findInFamily($familyId, $resourceId);
        if ($resource === null || !$this->policy->allows($actorId, $membership, $resource, $action)) {
            throw new ResourceNotAccessible();
        }

        return $resource;
    }
}
