<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalTutorQuota;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use PHPUnit\Framework\TestCase;

final class DbalTutorQuotaTest extends TestCase
{
    private Connection $db;
    private DbalTutorQuota $quota;

    private const FAMILY = '00000000-0000-4000-8000-000000099001';
    private const OTHER_FAMILY = '00000000-0000-4000-8000-000000099002';
    private const GUARDIAN = '00000000-0000-4000-8000-000000099003';
    private const OTHER_GUARDIAN = '00000000-0000-4000-8000-000000099004';
    private const STUDENT = '00000000-0000-4000-8000-000000099005';

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('Integration database is not configured.');
        }

        $this->db = ConnectionFactory::create($url);
        $this->db->beginTransaction();
        foreach ([self::FAMILY, self::OTHER_FAMILY] as $id) {
            $this->db->insert('family', ['id' => $id, 'display_name' => 'Quota demo']);
        }
        foreach ([self::GUARDIAN, self::OTHER_GUARDIAN, self::STUDENT] as $id) {
            $this->db->insert('app_user', [
                'id' => $id,
                'email' => $id . '@example.invalid',
                'password_hash' => 'dummy-test-only',
            ]);
        }
        $this->db->insert('family_membership', [
            'family_id' => self::FAMILY, 'user_id' => self::GUARDIAN, 'role' => 'guardian',
        ]);
        $this->db->insert('family_membership', [
            'family_id' => self::FAMILY, 'user_id' => self::OTHER_GUARDIAN, 'role' => 'guardian',
        ]);
        $this->db->insert('family_membership', [
            'family_id' => self::OTHER_FAMILY, 'user_id' => self::OTHER_GUARDIAN, 'role' => 'guardian',
        ]);
        $this->db->insert('student_profile', [
            'id' => '00000000-0000-4000-8000-000000099006',
            'family_id' => self::FAMILY, 'user_id' => self::STUDENT, 'display_name' => 'Demo 9',
        ]);
        $this->db->insert('family_membership', [
            'family_id' => self::FAMILY, 'user_id' => self::STUDENT,
            'role' => 'student', 'student_id' => '00000000-0000-4000-8000-000000099006',
        ]);
        $this->quota = new DbalTutorQuota($this->db);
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

    public function testTwentyCallsAreAllowedAndTwentyFirstIsRejected(): void
    {
        for ($i = 0; $i < 20; ++$i) {
            self::assertTrue($this->quota->consume(self::GUARDIAN, self::FAMILY));
        }
        self::assertFalse($this->quota->consume(self::GUARDIAN, self::FAMILY));
        self::assertSame(20, (int) $this->db->fetchOne(
            'SELECT request_count FROM tutor_daily_usage WHERE family_id = :family AND guardian_id = :guardian',
            ['family' => self::FAMILY, 'guardian' => self::GUARDIAN],
        ));
        // Another guardian and another family have independent usage buckets.
        self::assertTrue($this->quota->consume(self::OTHER_GUARDIAN, self::FAMILY));
        self::assertTrue($this->quota->consume(self::OTHER_GUARDIAN, self::OTHER_FAMILY));
    }

    public function testUnknownFamilyAndStudentNeverConsume(): void
    {
        self::assertFalse($this->quota->consume(self::GUARDIAN, self::OTHER_FAMILY));
        self::assertFalse($this->quota->consume(self::STUDENT, self::FAMILY));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT count(*) FROM tutor_daily_usage'));
    }

    public function testRevocationBlocksSubsequentConsumption(): void
    {
        self::assertTrue($this->quota->consume(self::GUARDIAN, self::FAMILY));
        $this->db->update('family_membership', ['is_active' => false], [
            'family_id' => self::FAMILY, 'user_id' => self::GUARDIAN,
        ], ['is_active' => ParameterType::BOOLEAN]);
        self::assertFalse($this->quota->consume(self::GUARDIAN, self::FAMILY));
        self::assertSame(1, (int) $this->db->fetchOne(
            'SELECT request_count FROM tutor_daily_usage WHERE family_id = :family AND guardian_id = :guardian',
            ['family' => self::FAMILY, 'guardian' => self::GUARDIAN],
        ));
    }
}
