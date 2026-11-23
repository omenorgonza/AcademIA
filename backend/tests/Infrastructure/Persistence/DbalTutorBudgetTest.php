<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalTutorBudget;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DbalTutorBudgetTest extends TestCase
{
    private const FAMILY_A = '00000000-0000-4000-8000-000000098001';
    private const FAMILY_B = '00000000-0000-4000-8000-000000098002';
    private const GUARDIAN_A = '00000000-0000-4000-8000-000000098003';
    private const GUARDIAN_B = '00000000-0000-4000-8000-000000098004';
    private const STUDENT = '00000000-0000-4000-8000-000000098005';

    private Connection $db;
    private DbalTutorBudget $budget;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('Database integration not configured.');
        }

        $this->db = ConnectionFactory::create($url);
        $this->db->beginTransaction();
        foreach ([self::FAMILY_A, self::FAMILY_B] as $id) {
            $this->db->insert('family', ['id' => $id, 'display_name' => 'Budget demo']);
        }
        foreach ([self::GUARDIAN_A, self::GUARDIAN_B, self::STUDENT] as $id) {
            $this->db->insert('app_user', [
                'id' => $id,
                'email' => $id . '@example.invalid',
                'password_hash' => 'test-placeholder',
            ]);
        }
        foreach ([
            [self::FAMILY_A, self::GUARDIAN_A, 'guardian'],
            [self::FAMILY_A, self::GUARDIAN_B, 'guardian'],
            [self::FAMILY_B, self::GUARDIAN_B, 'guardian'],
        ] as [$family, $user, $role]) {
            $this->db->insert('family_membership', [
                'family_id' => $family, 'user_id' => $user, 'role' => $role,
            ]);
        }
        $this->budget = new DbalTutorBudget($this->db);
    }

    protected function tearDown(): void
    {
        if (isset($this->db) && $this->db->isTransactionActive()) {
            $this->db->rollBack();
        }
        if (isset($this->db)) {
            $this->db->close();
        }
    }

    public function testSharedFamilyBudgetBlocksAcrossGuardians(): void
    {
        for ($i = 0; $i < 10; ++$i) {
            self::assertTrue($this->budget->reserve(self::GUARDIAN_A, self::FAMILY_A, 100, 100));
        }

        self::assertFalse($this->budget->reserve(self::GUARDIAN_B, self::FAMILY_A, 100, 1));
        self::assertSame(1000, (int) $this->db->fetchOne(
            'SELECT reserved_cents FROM tutor_daily_budget WHERE family_id = :family',
            ['family' => self::FAMILY_A],
        ));

        self::assertTrue($this->budget->reserve(self::GUARDIAN_B, self::FAMILY_B, 100, 100));
    }

    public function testTokenCeilingBlocksEvenWithRemainingCents(): void
    {
        for ($i = 0; $i < 12; ++$i) {
            self::assertTrue($this->budget->reserve(self::GUARDIAN_A, self::FAMILY_A, 8192, 1));
        }
        self::assertFalse($this->budget->reserve(self::GUARDIAN_A, self::FAMILY_A, 8192, 1));
        self::assertSame(98304, (int) $this->db->fetchOne(
            'SELECT reserved_tokens FROM tutor_daily_budget WHERE family_id = :family',
            ['family' => self::FAMILY_A],
        ));
    }

    public function testUnauthorizedAndRevokedGuardiansDoNotReserve(): void
    {
        self::assertFalse($this->budget->reserve(self::STUDENT, self::FAMILY_A, 100, 1));
        self::assertFalse($this->budget->reserve(self::GUARDIAN_A, self::FAMILY_B, 100, 1));
        self::assertTrue($this->budget->reserve(self::GUARDIAN_A, self::FAMILY_A, 100, 1));

        $this->db->update('family_membership', ['is_active' => false], [
            'family_id' => self::FAMILY_A, 'user_id' => self::GUARDIAN_A,
        ], ['is_active' => ParameterType::BOOLEAN]);

        self::assertFalse($this->budget->reserve(self::GUARDIAN_A, self::FAMILY_A, 100, 1));
        self::assertSame(1, (int) $this->db->fetchOne(
            'SELECT reserved_cents FROM tutor_daily_budget WHERE family_id = :family',
            ['family' => self::FAMILY_A],
        ));
    }

    public function testRejectsUnboundedCostEstimates(): void
    {
        foreach ([[0, 1], [1, 0], [8193, 1], [1, 101], [-1, 1]] as [$tokens, $cents]) {
            try {
                $this->budget->reserve(self::GUARDIAN_A, self::FAMILY_A, $tokens, $cents);
                self::fail('Expected rejection of invalid envelope.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        self::assertSame(0, (int) $this->db->fetchOne('SELECT count(*) FROM tutor_daily_budget'));
    }
}
