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

final class DbalTutorProviderProbeOutcomeTest extends TestCase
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

    public function testOnlyMatchingProbeCanCloseCircuitAndReplayIsIgnored(): void
    {
        $this->openAndCool('demo.correlated');
        $first = self::id(1);
        $other = self::id(2);
        self::assertTrue($this->leases->acquire('demo.correlated', $first));
        self::assertTrue($this->leases->release('demo.correlated', $first));

        self::assertFalse($this->outcomes->resolve('demo.correlated', $other, true));
        self::assertFalse($this->outcomes->resolve('demo.foreign', $first, true));
        self::assertFalse($this->circuit->canAttempt('demo.correlated'));

        // Legacy provider-wide reports cannot clear the pending probe.
        $this->circuit->reportSuccess('demo.correlated');
        $this->circuit->reportFailure('demo.correlated');
        self::assertFalse($this->circuit->canAttempt('demo.correlated'));
        self::assertFalse($this->leases->acquire('demo.correlated', $other));

        self::assertTrue($this->outcomes->resolve('demo.correlated', $first, true));
        self::assertFalse($this->outcomes->resolve('demo.correlated', $first, true));
        self::assertTrue($this->circuit->canAttempt('demo.correlated'));
        self::assertTrue($this->leases->acquire('demo.correlated', $other));
    }

    public function testFailedProbeReopensAndOldFeedbackCannotResolveNewProbe(): void
    {
        $this->openAndCool('demo.retry');
        $first = self::id(10);
        $second = self::id(11);
        self::assertTrue($this->leases->acquire('demo.retry', $first));
        self::assertTrue($this->outcomes->resolve('demo.retry', $first, false));
        // Completing the probe outcome does not release its concurrency lease.
        // The transport must release it explicitly before starting another probe.
        self::assertTrue($this->leases->release('demo.retry', $first));
        self::assertFalse($this->outcomes->resolve('demo.retry', $first, true));
        self::assertFalse($this->circuit->canAttempt('demo.retry'));

        // Allow the next recovery cycle after cooldown.
        $this->db->executeStatement(
            "UPDATE tutor_provider_circuit
             SET blocked_until = NOW() - INTERVAL '1 second'
             WHERE provider_key = :key",
            ['key' => 'demo.retry'],
        );
        self::assertTrue($this->leases->acquire('demo.retry', $second));
        self::assertFalse($this->outcomes->resolve('demo.retry', $first, true));
        self::assertFalse($this->circuit->canAttempt('demo.retry'));
        self::assertTrue($this->outcomes->resolve('demo.retry', $second, true));
        self::assertTrue($this->circuit->canAttempt('demo.retry'));
    }

    public function testMalformedInputAndUnknownLeaseFailClosed(): void
    {
        self::assertFalse($this->outcomes->resolve('demo.unknown', self::id(20), true));
        $this->expectException(InvalidArgumentException::class);
        $this->outcomes->resolve('bad key', self::id(21), true);
    }

    private function openAndCool(string $provider): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->circuit->reportFailure($provider);
        }
        $this->db->executeStatement(
            "UPDATE tutor_provider_circuit
             SET blocked_until = NOW() - INTERVAL '1 second'
             WHERE provider_key = :key",
            ['key' => $provider],
        );
    }

    private static function id(int $value): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', 97000 + $value);
    }
}
