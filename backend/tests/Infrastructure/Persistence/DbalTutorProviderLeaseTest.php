<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalTutorCircuitBreaker;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderLease;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderProbeOutcome;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DbalTutorProviderLeaseTest extends TestCase
{
    private Connection $db;
    private DbalTutorProviderLease $leases;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('Database integration unavailable.');
        }

        $this->db = ConnectionFactory::create($url);
        $this->db->beginTransaction();
        $this->leases = new DbalTutorProviderLease($this->db);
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

    public function testTwoParallelLeasesMaximumAndReleaseRestoresCapacity(): void
    {
        self::assertTrue($this->leases->acquire('demo.lease', self::id(1)));
        self::assertTrue($this->leases->acquire('demo.lease', self::id(2)));
        self::assertFalse($this->leases->acquire('demo.lease', self::id(3)));
        self::assertFalse($this->leases->acquire('demo.lease', self::id(1)));

        self::assertTrue($this->leases->release('demo.lease', self::id(1)));
        self::assertTrue($this->leases->release('demo.lease', self::id(1)));
        self::assertTrue($this->leases->acquire('demo.lease', self::id(3)));
        self::assertFalse($this->leases->acquire('demo.lease', self::id(1)));
    }

    public function testOpenCircuitBlocksAndCooldownAllowsSingleProbe(): void
    {
        $circuit = new DbalTutorCircuitBreaker($this->db);
        for ($i = 0; $i < 3; ++$i) {
            $circuit->reportFailure('demo.halfopen');
        }
        self::assertFalse($this->leases->acquire('demo.halfopen', self::id(10)));

        $this->db->executeStatement(
            "UPDATE tutor_provider_circuit
                SET blocked_until = NOW() - INTERVAL '1 second'
              WHERE provider_key = :key",
            ['key' => 'demo.halfopen'],
        );

        self::assertTrue($this->leases->acquire('demo.halfopen', self::id(10)));
        self::assertFalse($this->leases->acquire('demo.halfopen', self::id(11)));

        self::assertTrue($this->leases->release('demo.halfopen', self::id(10)));
        // Only the matching recovery lease can report a successful probe.
        self::assertTrue((new DbalTutorProviderProbeOutcome($this->db))->resolve(
            'demo.halfopen', self::id(10), true,
        ));
        self::assertTrue($this->leases->acquire('demo.halfopen', self::id(11)));
        self::assertTrue($this->leases->acquire('demo.halfopen', self::id(12)));
    }

    public function testReleasedHalfOpenProbeCannotBeReplacedUntilOutcome(): void
    {
        $circuit = new DbalTutorCircuitBreaker($this->db);
        for ($i = 0; $i < 3; ++$i) {
            $circuit->reportFailure('demo.single-probe');
        }
        $this->db->executeStatement(
            "UPDATE tutor_provider_circuit
                SET blocked_until = NOW() - INTERVAL '1 second'
              WHERE provider_key = :key",
            ['key' => 'demo.single-probe'],
        );

        self::assertTrue($this->leases->acquire('demo.single-probe', self::id(50)));
        self::assertTrue($this->leases->release('demo.single-probe', self::id(50)));
        self::assertFalse($this->leases->acquire('demo.single-probe', self::id(51)));
        self::assertSame(self::id(50), $this->db->fetchOne(
            'SELECT probe_lease_id FROM tutor_provider_circuit WHERE provider_key = :key',
            ['key' => 'demo.single-probe'],
        ));

        self::assertTrue((new DbalTutorProviderProbeOutcome($this->db))->resolve(
            'demo.single-probe', self::id(50), true,
        ));
        self::assertNull($this->db->fetchOne(
            'SELECT probe_lease_id FROM tutor_provider_circuit WHERE provider_key = :key',
            ['key' => 'demo.single-probe'],
        ));
        self::assertTrue($this->leases->acquire('demo.single-probe', self::id(51)));
        self::assertTrue($this->leases->acquire('demo.single-probe', self::id(52)));
    }

    public function testFailedProbeReopensCircuitForFullCooldown(): void
    {
        $circuit = new DbalTutorCircuitBreaker($this->db);
        for ($i = 0; $i < 3; ++$i) {
            self::assertTrue((new DbalTutorProviderProbeOutcome($this->db))->resolve(
            'demo.failed-probe', self::id(60), false,
        ));
        }
        $this->db->executeStatement(
            "UPDATE tutor_provider_circuit
                SET blocked_until = NOW() - INTERVAL '1 second'
              WHERE provider_key = :key",
            ['key' => 'demo.failed-probe'],
        );
        self::assertTrue($this->leases->acquire('demo.failed-probe', self::id(60)));
        self::assertTrue($this->leases->release('demo.failed-probe', self::id(60)));
        self::assertFalse($this->leases->acquire('demo.failed-probe', self::id(61)));

        $circuit->reportFailure('demo.failed-probe');
        self::assertFalse($circuit->canAttempt('demo.failed-probe'));
        self::assertSame(3, (int) $this->db->fetchOne(
            'SELECT consecutive_failures FROM tutor_provider_circuit WHERE provider_key = :key',
            ['key' => 'demo.failed-probe'],
        ));
        self::assertNull($this->db->fetchOne(
            'SELECT probe_lease_id FROM tutor_provider_circuit WHERE provider_key = :key',
            ['key' => 'demo.failed-probe'],
        ));
        self::assertFalse($this->leases->acquire('demo.failed-probe', self::id(61)));
    }

    public function testExpiredHalfOpenProbeStillBlocksAnotherProbe(): void
    {
        $circuit = new DbalTutorCircuitBreaker($this->db);
        for ($i = 0; $i < 3; ++$i) {
            $circuit->reportFailure('demo.expired-probe');
        }
        $this->db->executeStatement(
            "UPDATE tutor_provider_circuit
                SET blocked_until = NOW() - INTERVAL '1 second'
              WHERE provider_key = :key",
            ['key' => 'demo.expired-probe'],
        );
        self::assertTrue($this->leases->acquire('demo.expired-probe', self::id(70)));
        $this->db->executeStatement(
            "UPDATE tutor_provider_lease
                SET acquired_at = NOW() - INTERVAL '30 seconds',
                    expires_at = NOW() - INTERVAL '1 second'
              WHERE lease_id = :lease",
            ['lease' => self::id(70)],
        );
        self::assertFalse($this->leases->acquire('demo.expired-probe', self::id(71)));
    }

    public function testExpiryReclaimsCapacityButNeverReusesLeaseId(): void
    {
        self::assertTrue($this->leases->acquire('demo.expiry', self::id(20)));
        self::assertTrue($this->leases->acquire('demo.expiry', self::id(21)));
        $this->db->executeStatement(
            "UPDATE tutor_provider_lease
                SET expires_at = NOW() - INTERVAL '1 second',
                    acquired_at = NOW() - INTERVAL '30 seconds'
              WHERE lease_id = :id",
            ['id' => self::id(20)],
        );

        self::assertTrue($this->leases->acquire('demo.expiry', self::id(22)));
        self::assertFalse($this->leases->acquire('demo.expiry', self::id(20)));
        self::assertFalse($this->leases->acquire('demo.other', self::id(21)));
        self::assertFalse($this->leases->release('demo.other', self::id(21)));
    }

    public function testDifferentProvidersHaveSeparateCapacities(): void
    {
        self::assertTrue($this->leases->acquire('demo.a', self::id(30)));
        self::assertTrue($this->leases->acquire('demo.a', self::id(31)));
        self::assertTrue($this->leases->acquire('demo.b', self::id(32)));
        self::assertFalse($this->leases->release('demo.b', self::id(30)));
        self::assertFalse($this->leases->release('demo.b', self::id(31)));
        self::assertFalse($this->leases->release('demo.a', self::id(32)));
    }

    public function testRejectsUntrustedIdentifiers(): void
    {
        foreach ([
            ['UPPER', self::id(40)],
            ['../unsafe', self::id(41)],
            ['valid', 'not-uuid'],
        ] as [$key, $id]) {
            try {
                $this->leases->acquire($key, $id);
                self::fail('Untrusted lease identifiers were accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $this->leases->release('', self::id(42));
    }

    private static function id(int $value): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', 96000 + $value);
    }
}
