<?php

declare(strict_types=1);

namespace AcademIA\Tests\Access;

use AcademIA\Access\AccessAction;
use AcademIA\Access\AcademicResource;
use AcademIA\Access\FamilyAccessPolicy;
use AcademIA\Access\FamilyMembership;
use AcademIA\Access\FamilyRole;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class FamilyAccessPolicyTest extends TestCase
{
    private FamilyAccessPolicy $policy;

    protected function setUp(): void
    {
        $this->policy = new FamilyAccessPolicy();
    }

    public function testGuardianCanReadAndManageOwnFamilyResource(): void
    {
        $membership = new FamilyMembership('family-a', 'parent-a', FamilyRole::Guardian);
        $resource = new AcademicResource('notes-a', 'family-a', 'student-a');

        self::assertTrue($this->policy->allows('parent-a', $membership, $resource, AccessAction::Read));
        self::assertTrue($this->policy->allows('parent-a', $membership, $resource, AccessAction::Manage));
    }

    public function testGuardianCannotCrossFamilyBoundary(): void
    {
        $membership = new FamilyMembership('family-a', 'parent-a', FamilyRole::Guardian);
        $resource = new AcademicResource('notes-b', 'family-b', 'student-b');

        self::assertFalse($this->policy->allows('parent-a', $membership, $resource, AccessAction::Read));
        self::assertFalse($this->policy->allows('parent-a', $membership, $resource, AccessAction::Manage));
    }

    public function testStudentOnlyReadsOwnResource(): void
    {
        $membership = new FamilyMembership('family-a', 'user-a', FamilyRole::Student, true, 'student-a');
        $own = new AcademicResource('notes-a', 'family-a', 'student-a');
        $sibling = new AcademicResource('notes-b', 'family-a', 'student-b');

        self::assertTrue($this->policy->allows('user-a', $membership, $own, AccessAction::Read));
        self::assertFalse($this->policy->allows('user-a', $membership, $own, AccessAction::Manage));
        self::assertFalse($this->policy->allows('user-a', $membership, $sibling, AccessAction::Read));
    }

    public function testRevokedMembershipCannotAccessAnything(): void
    {
        $membership = new FamilyMembership('family-a', 'parent-a', FamilyRole::Guardian, false);
        self::assertFalse($this->policy->allows(
            'parent-a',
            $membership,
            new AcademicResource('r', 'family-a', 'student-a'),
            AccessAction::Read,
        ));
    }

    public function testImpersonationIsDenied(): void
    {
        $membership = new FamilyMembership('family-a', 'parent-a', FamilyRole::Guardian);
        self::assertFalse($this->policy->allows(
            'other-user',
            $membership,
            new AcademicResource('r', 'family-a', 'student-a'),
            AccessAction::Read,
        ));
    }

    public function testStudentMembershipRequiresProfile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new FamilyMembership('family-a', 'user-a', FamilyRole::Student);
    }

    public function testEmptyResourceIdentifierIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AcademicResource(' ', 'family-a', 'student-a');
    }
}
