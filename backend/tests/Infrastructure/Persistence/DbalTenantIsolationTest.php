<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Access\AccessAction;
use AcademIA\Access\FamilyAccessPolicy;
use AcademIA\Access\ResourceAccessService;
use AcademIA\Access\ResourceNotAccessible;
use AcademIA\Infrastructure\Persistence\DbalAcademicResourceRepository;
use AcademIA\Infrastructure\Persistence\DbalFamilyMembershipRepository;
use Doctrine\DBAL\Connection;
use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use Doctrine\DBAL\Exception\ForeignKeyConstraintViolationException;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\TestCase;

final class DbalTenantIsolationTest extends TestCase
{
    private Connection $connection;
    private ResourceAccessService $service;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if ($url === false || $url === '') {
            self::markTestSkipped('Integration database not configured.');
        }

        $this->connection = ConnectionFactory::create($url);
        $this->connection->beginTransaction();
        $this->service = new ResourceAccessService(
            new DbalFamilyMembershipRepository($this->connection),
            new DbalAcademicResourceRepository($this->connection),
            new FamilyAccessPolicy(),
        );

        foreach ([
            ['family', ['id' => self::id(1), 'display_name' => 'A']],
            ['family', ['id' => self::id(2), 'display_name' => 'B']],
            ['app_user', ['id' => self::id(3), 'email' => 'guardian-a@example.invalid', 'password_hash' => 'test-only-not-a-real-password']],
            ['app_user', ['id' => self::id(4), 'email' => 'student-a@example.invalid', 'password_hash' => 'test-only-not-a-real-password']],
            ['app_user', ['id' => self::id(5), 'email' => 'guardian-b@example.invalid', 'password_hash' => 'test-only-not-a-real-password']],
            ['student_profile', ['id' => self::id(6), 'family_id' => self::id(1), 'user_id' => self::id(4), 'display_name' => 'Student A']],
            ['student_profile', ['id' => self::id(7), 'family_id' => self::id(2), 'display_name' => 'Student B']],
            ['family_membership', ['family_id' => self::id(1), 'user_id' => self::id(3), 'role' => 'guardian']],
            ['family_membership', ['family_id' => self::id(1), 'user_id' => self::id(4), 'role' => 'student', 'student_id' => self::id(6)]],
            ['family_membership', ['family_id' => self::id(2), 'user_id' => self::id(5), 'role' => 'guardian']],
            ['academic_resource', ['id' => self::id(8), 'family_id' => self::id(1), 'student_id' => self::id(6), 'kind' => 'material']],
            ['academic_resource', ['id' => self::id(9), 'family_id' => self::id(2), 'student_id' => self::id(7), 'kind' => 'material']],
        ] as [$table, $record]) {
            $this->connection->insert($table, $record);
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->connection) && $this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    public function testGuardianCanManageOwnResource(): void
    {
        $resource = $this->service->assertAllowed(
            self::id(3), self::id(1), self::id(8), AccessAction::Manage,
        );

        self::assertSame(self::id(8), $resource->id);
    }

    public function testGuardianCannotReadResourceFromOtherFamily(): void
    {
        $this->expectException(ResourceNotAccessible::class);
        $this->service->assertAllowed(
            self::id(3), self::id(1), self::id(9), AccessAction::Read,
        );
    }

    public function testStudentCannotManageMaterial(): void
    {
        $this->expectException(ResourceNotAccessible::class);
        $this->service->assertAllowed(
            self::id(4), self::id(1), self::id(8), AccessAction::Manage,
        );
    }

    public function testRevokedMembershipDeniesAccessImmediately(): void
    {
        $this->connection->update(
            'family_membership',
            ['is_active' => false],
            ['family_id' => self::id(1), 'user_id' => self::id(3)],
            ['is_active' => ParameterType::BOOLEAN],
        );

        $this->expectException(ResourceNotAccessible::class);
        $this->service->assertAllowed(
            self::id(3), self::id(1), self::id(8), AccessAction::Read,
        );
    }

    public function testDeactivatedUserLosesAccessEvenWithActiveMembership(): void
    {
        $this->connection->update(
            'app_user',
            ['is_active' => false],
            ['id' => self::id(3)],
            ['is_active' => ParameterType::BOOLEAN],
        );

        $this->expectException(ResourceNotAccessible::class);
        $this->service->assertAllowed(
            self::id(3), self::id(1), self::id(8), AccessAction::Read,
        );
    }

    public function testStudentMembershipCannotPointAtAnotherUsersProfile(): void
    {
        $this->connection->insert('app_user', [
            'id' => self::id(11),
            'email' => 'intruder@example.invalid',
            'password_hash' => 'not-a-password',
        ]);

        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->connection->insert('family_membership', [
            'family_id' => self::id(1),
            'user_id' => self::id(11),
            'role' => 'student',
            'student_id' => self::id(6),
        ]);
    }

    public function testDatabaseRefusesCrossFamilyStudentReference(): void
    {
        $this->expectException(ForeignKeyConstraintViolationException::class);
        $this->connection->insert('academic_resource', [
            'id' => self::id(10),
            'family_id' => self::id(1),
            'student_id' => self::id(7),
            'kind' => 'material',
        ]);
    }

    private static function id(int $number): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', $number);
    }
}
