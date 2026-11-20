<?php

declare(strict_types=1);

namespace AcademIA\Tests\Access;

use AcademIA\Access\AccessAction;
use AcademIA\Access\AcademicResource;
use AcademIA\Access\AcademicResourceRepository;
use AcademIA\Access\FamilyAccessPolicy;
use AcademIA\Access\FamilyMembership;
use AcademIA\Access\FamilyMembershipRepository;
use AcademIA\Access\FamilyRole;
use AcademIA\Access\ResourceAccessService;
use AcademIA\Access\ResourceNotAccessible;
use PHPUnit\Framework\TestCase;

final class ResourceAccessServiceTest extends TestCase
{
    private function service(?FamilyMembership $membership, ?AcademicResource $resource): ResourceAccessService
    {
        $memberships = new class($membership) implements FamilyMembershipRepository {
            public function __construct(private readonly ?FamilyMembership $membership) {}

            public function findActive(string $actorId, string $familyId): ?FamilyMembership
            {
                return $this->membership !== null
                    && $this->membership->active
                    && $this->membership->userId === $actorId
                    && $this->membership->familyId === $familyId
                    ? $this->membership : null;
            }
        };

        $resources = new class($resource) implements AcademicResourceRepository {
            public function __construct(private readonly ?AcademicResource $resource) {}

            public function findInFamily(string $familyId, string $resourceId): ?AcademicResource
            {
                return $this->resource !== null
                    && $this->resource->familyId === $familyId
                    && $this->resource->id === $resourceId
                    ? $this->resource : null;
            }
        };

        return new ResourceAccessService($memberships, $resources, new FamilyAccessPolicy());
    }

    public function testGuardianCanRetrieveResourceInOwnFamily(): void
    {
        $resource = new AcademicResource('notes', 'family-a', 'student-a');
        $service = $this->service(
            new FamilyMembership('family-a', 'parent', FamilyRole::Guardian),
            $resource,
        );

        self::assertSame($resource, $service->assertAllowed(
            'parent', 'family-a', 'notes', AccessAction::Manage,
        ));
    }

    public function testStudentCannotReadSiblingResource(): void
    {
        $service = $this->service(
            new FamilyMembership('family-a', 'user-a', FamilyRole::Student, true, 'student-a'),
            new AcademicResource('sibling-notes', 'family-a', 'student-b'),
        );

        $this->expectException(ResourceNotAccessible::class);
        $service->assertAllowed('user-a', 'family-a', 'sibling-notes', AccessAction::Read);
    }

    public function testActorCannotReadResourceInOtherFamily(): void
    {
        $service = $this->service(
            new FamilyMembership('family-a', 'guardian', FamilyRole::Guardian),
            new AcademicResource('secret', 'family-b', 'student-b'),
        );

        $this->expectException(ResourceNotAccessible::class);
        $service->assertAllowed('guardian', 'family-a', 'secret', AccessAction::Read);
    }

    public function testRevokedMembershipCannotReadResource(): void
    {
        $service = $this->service(
            new FamilyMembership('family-a', 'parent', FamilyRole::Guardian, false),
            new AcademicResource('notes', 'family-a', 'student-a'),
        );

        $this->expectException(ResourceNotAccessible::class);
        $service->assertAllowed('parent', 'family-a', 'notes', AccessAction::Read);
    }

    public function testNotFoundAndUnauthorizedShareSameFailureType(): void
    {
        $service = $this->service(
            new FamilyMembership('family-a', 'parent', FamilyRole::Guardian),
            null,
        );

        $this->expectException(ResourceNotAccessible::class);
        $service->assertAllowed('parent', 'family-a', 'missing', AccessAction::Read);
    }
}
