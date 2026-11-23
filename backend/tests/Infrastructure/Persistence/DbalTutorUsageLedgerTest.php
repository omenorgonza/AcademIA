<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalTutorUsageLedger;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DbalTutorUsageLedgerTest extends TestCase
{
    private const FAMILY_A = '00000000-0000-4000-8000-000000097001';
    private const FAMILY_B = '00000000-0000-4000-8000-000000097002';
    private const GUARDIAN_A = '00000000-0000-4000-8000-000000097003';
    private const GUARDIAN_B = '00000000-0000-4000-8000-000000097004';
    private const UNAUTHORIZED = '00000000-0000-4000-8000-000000097005';

    private Connection $db;
    private DbalTutorUsageLedger $ledger;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('Integration database not configured.');
        }

        $this->db = ConnectionFactory::create($url);
        $this->db->beginTransaction();
        foreach ([self::FAMILY_A, self::FAMILY_B] as $id) {
            $this->db->insert('family', ['id' => $id, 'display_name' => 'Ledger demo']);
        }
        foreach ([self::GUARDIAN_A, self::GUARDIAN_B, self::UNAUTHORIZED] as $id) {
            $this->db->insert('app_user', [
                'id' => $id, 'email' => $id . '@example.invalid',
                'password_hash' => 'only-for-test',
            ]);
        }
        foreach ([
            [self::FAMILY_A, self::GUARDIAN_A],
            [self::FAMILY_A, self::GUARDIAN_B],
            [self::FAMILY_B, self::GUARDIAN_B],
        ] as [$family, $actor]) {
            $this->db->insert('family_membership', [
                'family_id' => $family, 'user_id' => $actor, 'role' => 'guardian',
            ]);
        }
        $this->ledger = new DbalTutorUsageLedger($this->db);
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

    public function testDuplicateReservationCannotDispatchOrChargeAgain(): void
    {
        $id = self::id(1);
        self::assertTrue($this->ledger->reserve($id, self::GUARDIAN_A, self::FAMILY_A, 500, 20));
        self::assertFalse($this->ledger->reserve($id, self::GUARDIAN_A, self::FAMILY_A, 500, 20));
        self::assertFalse($this->ledger->reserve($id, self::GUARDIAN_B, self::FAMILY_B, 500, 20));
        self::assertSame(20, $this->cents(self::FAMILY_A));
        self::assertSame(1, (int) $this->db->fetchOne('SELECT count(*) FROM tutor_budget_operation'));
    }

    public function testVerifiedSettlementReleasesUnusedCapacityAndIsIdempotent(): void
    {
        $id = self::id(2);
        self::assertTrue($this->ledger->reserve($id, self::GUARDIAN_A, self::FAMILY_A, 1000, 80));
        self::assertTrue($this->ledger->settle($id, self::GUARDIAN_A, self::FAMILY_A, 300, 12));
        self::assertSame(12, $this->cents(self::FAMILY_A));
        self::assertSame(300, $this->tokens(self::FAMILY_A));

        self::assertTrue($this->ledger->settle($id, self::GUARDIAN_A, self::FAMILY_A, 300, 12));
        self::assertFalse($this->ledger->settle($id, self::GUARDIAN_A, self::FAMILY_A, 301, 12));
        self::assertFalse($this->ledger->reserve($id, self::GUARDIAN_A, self::FAMILY_A, 1000, 80));
        self::assertSame(12, $this->cents(self::FAMILY_A));
        self::assertSame(300, $this->tokens(self::FAMILY_A));
    }

    public function testInvalidAndOverLimitSettlementsRetainReservation(): void
    {
        $id = self::id(3);
        self::assertTrue($this->ledger->reserve($id, self::GUARDIAN_A, self::FAMILY_A, 100, 9));
        self::assertFalse($this->ledger->settle($id, self::GUARDIAN_A, self::FAMILY_A, 101, 1));
        self::assertFalse($this->ledger->settle($id, self::GUARDIAN_A, self::FAMILY_A, 1, 10));
        self::assertFalse($this->ledger->settle($id, self::GUARDIAN_B, self::FAMILY_A, 1, 1));
        self::assertFalse($this->ledger->settle($id, self::GUARDIAN_A, self::FAMILY_B, 1, 1));
        self::assertSame(9, $this->cents(self::FAMILY_A));
        self::assertSame(100, $this->tokens(self::FAMILY_A));
    }

    public function testSharedBudgetIncludesUnsettledAndSettledUsage(): void
    {
        for ($i = 1; $i <= 10; ++$i) {
            self::assertTrue($this->ledger->reserve(self::id(100 + $i), self::GUARDIAN_A, self::FAMILY_A, 100, 100));
        }
        self::assertFalse($this->ledger->reserve(self::id(200), self::GUARDIAN_B, self::FAMILY_A, 100, 1));
        self::assertTrue($this->ledger->settle(self::id(101), self::GUARDIAN_A, self::FAMILY_A, 50, 10));
        self::assertTrue($this->ledger->reserve(self::id(201), self::GUARDIAN_B, self::FAMILY_A, 100, 20));
        self::assertSame(930, $this->cents(self::FAMILY_A));
        self::assertTrue($this->ledger->reserve(self::id(202), self::GUARDIAN_B, self::FAMILY_B, 100, 100));
        self::assertSame(100, $this->cents(self::FAMILY_B));
    }

    public function testUnauthorizedOrRevokedGuardianCannotReserve(): void
    {
        self::assertFalse($this->ledger->reserve(self::id(4), self::UNAUTHORIZED, self::FAMILY_A, 100, 1));
        self::assertFalse($this->ledger->reserve(self::id(5), self::GUARDIAN_A, self::FAMILY_B, 100, 1));
        $this->db->update('family_membership', ['is_active' => false], [
            'family_id' => self::FAMILY_A, 'user_id' => self::GUARDIAN_A,
        ], ['is_active' => ParameterType::BOOLEAN]);
        self::assertFalse($this->ledger->reserve(self::id(6), self::GUARDIAN_A, self::FAMILY_A, 100, 1));
    }

    public function testInvalidInputsAreRejectedBeforeDatabaseWrites(): void
    {
        foreach ([['bad', 1, 1], [self::id(7), 0, 1], [self::id(8), 8193, 1],
            [self::id(9), 1, 0], [self::id(10), 1, 101]] as [$id, $tokens, $cents]) {
            try {
                $this->ledger->reserve($id, self::GUARDIAN_A, self::FAMILY_A, $tokens, $cents);
                self::fail('Invalid reservation accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $this->ledger->settle(self::id(11), self::GUARDIAN_A, self::FAMILY_A, -1, 0);
    }

    private function cents(string $family): int
    {
        return (int) $this->db->fetchOne(
            'SELECT reserved_cents FROM tutor_daily_budget WHERE family_id = :family',
            ['family' => $family],
        );
    }

    private function tokens(string $family): int
    {
        return (int) $this->db->fetchOne(
            'SELECT reserved_tokens FROM tutor_daily_budget WHERE family_id = :family',
            ['family' => $family],
        );
    }

    private static function id(int $value): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', $value + 97000);
    }
}
