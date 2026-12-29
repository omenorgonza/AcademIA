<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalTutorCircuitBreaker;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderLease;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderProbeOutcome;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

/**
 * SPEC-041 (A-05): a half-open probe without outcome signal must not block forever.
 * Simulated clock: NOW() is frozen inside the test transaction and stored timestamps are shifted.
 */
final class DbalTutorProbeSignalDeadlineTest extends TestCase
{
    private Connection $db;
    private DbalTutorCircuitBreaker $circuit;
    private DbalTutorProviderLease $leases;
    private DbalTutorProviderProbeOutcome $outcomes;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('Database integration unavailable.');
        }

        $this->db = ConnectionFactory::create($url);
        $this->db->beginTransaction();
        $this->circuit = new DbalTutorCircuitBreaker($this->db);
        $this->leases = new DbalTutorProviderLease($this->db);
        $this->outcomes = new DbalTutorProviderProbeOutcome($this->db);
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

    public function testSilentProbeCountsAsFailureAndCircuitRecoversAfterCooldown(): void
    {
        $this->openAndCool('demo.silent');
        self::assertTrue($this->leases->acquire('demo.silent', self::id(1)));
        self::assertTrue($this->leases->release('demo.silent', self::id(1)));
        self::assertFalse($this->circuit->canAttempt('demo.silent'));
        self::assertFalse($this->leases->acquire('demo.silent', self::id(2)));

        // 61 s later the outcome never arrived: failed probe, cooldown until deadline + 60 s.
        $this->shiftAcquired(self::id(1), 61);
        self::assertFalse($this->circuit->canAttempt('demo.silent'));
        self::assertFalse($this->leases->acquire('demo.silent', self::id(3)));
        $row = $this->circuitRow('demo.silent');
        self::assertNull($row['probe_lease_id']);
        self::assertSame(3, (int) $row['consecutive_failures']);
        self::assertContains($row['blocked'], [true, 't', '1', 1]);

        // A late signal for the expired probe cannot change the circuit.
        self::assertFalse($this->outcomes->resolve('demo.silent', self::id(1), true));
        self::assertFalse($this->circuit->canAttempt('demo.silent'));

        $this->db->executeStatement(
            "UPDATE tutor_provider_circuit SET blocked_until = NOW() - INTERVAL '1 second'
              WHERE provider_key = :key",
            ['key' => 'demo.silent'],
        );
        self::assertTrue($this->circuit->canAttempt('demo.silent'));
        self::assertTrue($this->leases->acquire('demo.silent', self::id(4)));
        self::assertFalse($this->leases->acquire('demo.silent', self::id(5)));
        self::assertTrue($this->outcomes->resolve('demo.silent', self::id(4), true));
        self::assertTrue($this->circuit->canAttempt('demo.silent'));
    }

    public function testProbeSilentPastWholeWindowAllowsANewProbeInOneAcquire(): void
    {
        $this->openAndCool('demo.silent-long');
        self::assertTrue($this->leases->acquire('demo.silent-long', self::id(10)));
        $this->shiftAcquired(self::id(10), 121);

        self::assertTrue($this->circuit->canAttempt('demo.silent-long'));
        self::assertTrue($this->leases->acquire('demo.silent-long', self::id(11)));
        self::assertSame(self::id(11), $this->circuitRow('demo.silent-long')['probe_lease_id']);
        self::assertFalse($this->leases->acquire('demo.silent-long', self::id(12)));
    }

    public function testOutcomeIsAcceptedUpToTheDeadlineOnly(): void
    {
        $this->openAndCool('demo.deadline');
        self::assertTrue($this->leases->acquire('demo.deadline', self::id(20)));
        $this->shiftAcquired(self::id(20), 59);
        self::assertTrue($this->outcomes->resolve('demo.deadline', self::id(20), true));
        self::assertTrue($this->circuit->canAttempt('demo.deadline'));

        $this->openAndCool('demo.late');
        self::assertTrue($this->leases->acquire('demo.late', self::id(21)));
        $this->shiftAcquired(self::id(21), 60);
        self::assertFalse($this->outcomes->resolve('demo.late', self::id(21), true));
        self::assertFalse($this->circuit->canAttempt('demo.late'));
    }

    public function testProbeWithoutLeaseRowDoesNotBlockForever(): void
    {
        $this->openAndCool('demo.orphan');
        $this->db->executeStatement(
            'UPDATE tutor_provider_circuit SET probe_lease_id = :lease WHERE provider_key = :key',
            ['lease' => self::id(30), 'key' => 'demo.orphan'],
        );

        self::assertTrue($this->circuit->canAttempt('demo.orphan'));
        self::assertTrue($this->leases->acquire('demo.orphan', self::id(31)));
        self::assertSame(self::id(31), $this->circuitRow('demo.orphan')['probe_lease_id']);
    }

    private function openAndCool(string $provider): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->circuit->reportFailure($provider);
        }
        $this->db->executeStatement(
            "UPDATE tutor_provider_circuit SET blocked_until = NOW() - INTERVAL '1 second'
              WHERE provider_key = :key",
            ['key' => $provider],
        );
    }

    private function shiftAcquired(string $leaseId, int $secondsAgo): void
    {
        $this->db->executeStatement(
            'UPDATE tutor_provider_lease
                SET acquired_at = NOW() - make_interval(secs => CAST(:ago AS integer)),
                    expires_at = NOW() - make_interval(secs => CAST(:ago AS integer))
                                 + INTERVAL \'15 seconds\'
              WHERE lease_id = :lease',
            ['ago' => $secondsAgo, 'lease' => $leaseId],
        );
    }

    /** @return array<string, mixed> */
    private function circuitRow(string $provider): array
    {
        $row = $this->db->fetchAssociative(
            'SELECT consecutive_failures, probe_lease_id,
                    blocked_until IS NOT NULL AND blocked_until > NOW() AS blocked
               FROM tutor_provider_circuit WHERE provider_key = :key',
            ['key' => $provider],
        );
        self::assertIsArray($row);

        return $row;
    }

    private static function id(int $value): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', 95000 + $value);
    }
}
