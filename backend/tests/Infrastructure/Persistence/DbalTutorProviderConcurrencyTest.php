<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalTutorCircuitBreaker;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderLease;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderLeaseRetention;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderProbeOutcome;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use PHPUnit\Framework\TestCase;

/**
 * Contention tests using two physically distinct PostgreSQL connections.
 * A short server-side lock timeout proves that the competing operation cannot
 * bypass the per-provider row lock. No subprocess or sleeping is required.
 */
final class DbalTutorProviderConcurrencyTest extends TestCase
{
    private Connection $first;
    private Connection $second;
    private string $provider;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('Database integration unavailable.');
        }

        $this->first = ConnectionFactory::create($url);
        $this->second = ConnectionFactory::create($url);
        $this->provider = 'race.' . bin2hex(random_bytes(10));
        // No outer test transaction: both connections must see committed setup.
        $this->second->executeStatement("SET lock_timeout = '200ms'");
    }

    protected function tearDown(): void
    {
        if (!isset($this->first)) {
            return;
        }

        foreach ([$this->second, $this->first] as $connection) {
            if ($connection->isTransactionActive()) {
                $connection->rollBack();
            }
        }

        // Failures must not leave test-only provider data in the shared DB.
        foreach (['tutor_provider_lease_id', 'tutor_provider_lease', 'tutor_provider_circuit'] as $table) {
            $this->first->executeStatement(
                "DELETE FROM {$table} WHERE provider_key IN (:key, :other)",
                ['key' => $this->provider, 'other' => $this->provider . '-b'],
            );
        }
        $this->second->close();
        $this->first->close();
    }

    public function testCompetingAcquisitionCannotBypassCircuitRowLock(): void
    {
        $lease1 = self::id(1);
        $lease2 = self::id(2);
        $leases1 = new DbalTutorProviderLease($this->first);
        $leases2 = new DbalTutorProviderLease($this->second);

        // First connection holds an uncommitted lease acquisition/row lock.
        $this->first->beginTransaction();
        self::assertTrue($leases1->acquire($this->provider, $lease1));

        self::assertLockTimeout(function () use ($leases2, $lease2): void {
            $leases2->acquire($this->provider, $lease2);
        });

        $this->first->commit();
        self::assertTrue($leases2->acquire($this->provider, $lease2));
        self::assertFalse($leases2->acquire($this->provider, self::id(3)));
    }

    public function testCompetingAcquisitionCannotReplaceUnresolvedHalfOpenProbe(): void
    {
        $this->openAndCool();
        $leases1 = new DbalTutorProviderLease($this->first);
        $leases2 = new DbalTutorProviderLease($this->second);

        $this->first->beginTransaction();
        self::assertTrue($leases1->acquire($this->provider, self::id(10)));

        self::assertLockTimeout(function () use ($leases2): void {
            $leases2->acquire($this->provider, self::id(11));
        });

        $this->first->commit();
        self::assertTrue($leases1->release($this->provider, self::id(10)));
        self::assertFalse($leases2->acquire($this->provider, self::id(11)));

        $outcomes = new DbalTutorProviderProbeOutcome($this->second);
        self::assertFalse($outcomes->resolve($this->provider, self::id(11), true));
        self::assertTrue($outcomes->resolve($this->provider, self::id(10), true));
        self::assertTrue($leases2->acquire($this->provider, self::id(11)));
    }

    public function testCompetingFeedbackCannotClearProbeWhileAnotherConnectionHoldsLock(): void
    {
        $this->openAndCool();
        $leases = new DbalTutorProviderLease($this->first);
        $outcomes = new DbalTutorProviderProbeOutcome($this->second);
        $lease = self::id(20);

        self::assertTrue($leases->acquire($this->provider, $lease));
        $this->first->beginTransaction();
        $this->first->fetchOne(
            'SELECT provider_key FROM tutor_provider_circuit WHERE provider_key = :key FOR UPDATE',
            ['key' => $this->provider],
        );

        self::assertLockTimeout(function () use ($outcomes, $lease): void {
            $outcomes->resolve($this->provider, $lease, true);
        });

        $this->first->commit();
        self::assertTrue($outcomes->resolve($this->provider, $lease, true));
        self::assertFalse($outcomes->resolve($this->provider, $lease, true));
    }

    public function testSilentProbeRecoveryGrantsASingleNewProbeUnderContention(): void
    {
        $this->openAndCool();
        $leases1 = new DbalTutorProviderLease($this->first);
        $leases2 = new DbalTutorProviderLease($this->second);
        self::assertTrue($leases1->acquire($this->provider, self::id(30)));
        // Simulated clock: the probe never reported and its whole window has passed.
        $this->first->executeStatement(
            "UPDATE tutor_provider_lease SET acquired_at = NOW() - INTERVAL '121 seconds',
                    expires_at = NOW() - INTERVAL '106 seconds'
              WHERE lease_id = :lease",
            ['lease' => self::id(30)],
        );

        $this->first->beginTransaction();
        self::assertTrue($leases1->acquire($this->provider, self::id(31)));
        self::assertLockTimeout(function () use ($leases2): void {
            $leases2->acquire($this->provider, self::id(32));
        });
        $this->first->commit();

        self::assertFalse($leases2->acquire($this->provider, self::id(32)));
        self::assertFalse((new DbalTutorCircuitBreaker($this->second))->canAttempt($this->provider));
        $outcomes = new DbalTutorProviderProbeOutcome($this->second);
        self::assertFalse($outcomes->resolve($this->provider, self::id(30), true));
        self::assertTrue($outcomes->resolve($this->provider, self::id(31), true));
    }

    public function testSameLeaseIdCannotBeGrantedToTwoProvidersConcurrently(): void
    {
        $leases1 = new DbalTutorProviderLease($this->first);
        $leases2 = new DbalTutorProviderLease($this->second);
        $other = $this->provider . '-b';

        $this->first->beginTransaction();
        self::assertTrue($leases1->acquire($this->provider, self::id(40)));
        self::assertLockTimeout(function () use ($leases2, $other): void {
            $leases2->acquire($other, self::id(40));
        });
        $this->first->commit();

        self::assertFalse($leases2->acquire($other, self::id(40)));
        self::assertTrue($leases2->acquire($other, self::id(41)));
    }

    public function testConcurrentPurgeWaitsAndThenFindsNothingLeft(): void
    {
        $leases = new DbalTutorProviderLease($this->first);
        self::assertTrue($leases->acquire($this->provider, self::id(50)));
        $this->first->executeStatement(
            "UPDATE tutor_provider_lease SET acquired_at = NOW() - INTERVAL '31 days',
                    expires_at = NOW() - INTERVAL '31 days' + INTERVAL '15 seconds'
              WHERE lease_id = :lease",
            ['lease' => self::id(50)],
        );

        $this->first->beginTransaction();
        self::assertGreaterThanOrEqual(1, (new DbalTutorProviderLeaseRetention($this->first))->purgeOlderThan(30));
        $retention2 = new DbalTutorProviderLeaseRetention($this->second);
        self::assertLockTimeout(static function () use ($retention2): void {
            $retention2->purgeOlderThan(30);
        });
        $this->first->commit();

        self::assertSame(0, $retention2->purgeOlderThan(30));
        self::assertFalse($leases->acquire($this->provider, self::id(50)));
    }

    private function openAndCool(): void
    {
        $circuit = new DbalTutorCircuitBreaker($this->first);
        for ($i = 0; $i < 3; ++$i) {
            $circuit->reportFailure($this->provider);
        }
        $this->first->executeStatement(
            "UPDATE tutor_provider_circuit SET blocked_until = NOW() - INTERVAL '1 second'
             WHERE provider_key = :key",
            ['key' => $this->provider],
        );
    }

    private static function assertLockTimeout(callable $attempt): void
    {
        try {
            $attempt();
            self::fail('The competing connection bypassed the circuit row lock.');
        } catch (DbalException $exception) {
            // PostgreSQL 55P03: lock_not_available, raised by lock_timeout.
            self::assertStringContainsString('55P03', $exception->getMessage());
        }
    }

    private static function id(int $suffix): string
    {
        return sprintf('00000000-0000-4000-8000-%012d', 98000 + $suffix);
    }
}
