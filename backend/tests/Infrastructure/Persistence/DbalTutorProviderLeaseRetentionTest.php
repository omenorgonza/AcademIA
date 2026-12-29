<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalTutorCircuitBreaker;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderLease;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderLeaseRetention;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** SPEC-041 (A-12): idempotent lease purge that never frees an ID for reuse. */
final class DbalTutorProviderLeaseRetentionTest extends TestCase
{
    private Connection $db;
    private DbalTutorProviderLease $leases;
    private DbalTutorProviderLeaseRetention $retention;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('Database integration unavailable.');
        }

        $this->db = ConnectionFactory::create($url);
        $this->db->beginTransaction();
        $this->leases = new DbalTutorProviderLease($this->db);
        $this->retention = new DbalTutorProviderLeaseRetention($this->db);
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

    public function testPurgeIsIdempotentAndKeepsRecentLeases(): void
    {
        self::assertTrue($this->leases->acquire('demo.retention', self::id(1)));
        self::assertTrue($this->leases->acquire('demo.retention', self::id(2)));
        self::assertTrue($this->leases->release('demo.retention', self::id(1)));
        $this->age(self::id(1), 31);

        self::assertGreaterThanOrEqual(1, $this->retention->purgeOlderThan(30));
        self::assertFalse($this->leaseExists(self::id(1)));
        self::assertTrue($this->leaseExists(self::id(2)));
        self::assertSame(0, $this->retention->purgeOlderThan(30));
        self::assertTrue($this->leaseExists(self::id(2)));
    }

    public function testPurgedIdIsNeverReused(): void
    {
        self::assertTrue($this->leases->acquire('demo.reuse', self::id(10)));
        $this->age(self::id(10), 31);
        $this->retention->purgeOlderThan(30);
        self::assertFalse($this->leaseExists(self::id(10)));

        self::assertFalse($this->leases->acquire('demo.reuse', self::id(10)));
        self::assertFalse($this->leases->acquire('demo.reuse-other', self::id(10)));
        self::assertFalse($this->leases->release('demo.reuse', self::id(10)));
        self::assertTrue($this->leases->acquire('demo.reuse', self::id(11)));
    }

    public function testLeaseFromBeforeTheRegistryIsRegisteredWhenPurged(): void
    {
        self::assertTrue($this->leases->acquire('demo.legacy', self::id(20)));
        $this->db->executeStatement(
            'DELETE FROM tutor_provider_lease_id WHERE lease_id = :lease',
            ['lease' => self::id(20)],
        );
        $this->age(self::id(20), 31);
        $this->retention->purgeOlderThan(30);

        self::assertFalse($this->leaseExists(self::id(20)));
        self::assertFalse($this->leases->acquire('demo.legacy', self::id(20)));
    }

    public function testUnresolvedProbeLeaseIsKeptUntilTheCircuitMovesOn(): void
    {
        $circuit = new DbalTutorCircuitBreaker($this->db);
        for ($i = 0; $i < 3; ++$i) {
            $circuit->reportFailure('demo.probe-retention');
        }
        $this->db->executeStatement(
            "UPDATE tutor_provider_circuit SET blocked_until = NOW() - INTERVAL '1 second'
              WHERE provider_key = :key",
            ['key' => 'demo.probe-retention'],
        );
        self::assertTrue($this->leases->acquire('demo.probe-retention', self::id(30)));
        $this->age(self::id(30), 31);

        $this->retention->purgeOlderThan(30);
        self::assertTrue($this->leaseExists(self::id(30)));

        // The silent probe is failed by the next acquisition; then it can be purged.
        self::assertTrue($this->leases->acquire('demo.probe-retention', self::id(31)));
        $this->retention->purgeOlderThan(30);
        self::assertFalse($this->leaseExists(self::id(30)));
        self::assertTrue($this->leaseExists(self::id(31)));
    }

    public function testRetentionOutsideAllowedRangeIsRejected(): void
    {
        foreach ([0, 366] as $days) {
            try {
                $this->retention->purgeOlderThan($days);
                self::fail('Out-of-range retention accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    private function age(string $leaseId, int $days): void
    {
        $this->db->executeStatement(
            "UPDATE tutor_provider_lease
                SET acquired_at = NOW() - make_interval(days => CAST(:days AS integer)),
                    expires_at = NOW() - make_interval(days => CAST(:days AS integer))
                                 + INTERVAL '15 seconds'
              WHERE lease_id = :lease",
            ['days' => $days, 'lease' => $leaseId],
        );
    }

    private function leaseExists(string $leaseId): bool
    {
        return $this->db->fetchOne(
            'SELECT 1 FROM tutor_provider_lease WHERE lease_id = :lease',
            ['lease' => $leaseId],
        ) !== false;
    }

    private static function id(int $value): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', 94000 + $value);
    }
}
