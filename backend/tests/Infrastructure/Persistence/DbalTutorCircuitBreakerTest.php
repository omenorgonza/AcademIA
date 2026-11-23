<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Persistence;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalTutorCircuitBreaker;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DbalTutorCircuitBreakerTest extends TestCase
{
    private Connection $db;
    private DbalTutorCircuitBreaker $breaker;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('Integration database not configured.');
        }

        $this->db = ConnectionFactory::create($url);
        $this->db->beginTransaction();
        $this->breaker = new DbalTutorCircuitBreaker($this->db);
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

    public function testThirdFailureOpensCircuitAndSuccessfulRecoveryClosesIt(): void
    {
        self::assertTrue($this->breaker->canAttempt('demo.test'));
        $this->breaker->reportFailure('demo.test');
        $this->breaker->reportFailure('demo.test');
        self::assertTrue($this->breaker->canAttempt('demo.test'));

        $this->breaker->reportFailure('demo.test');
        self::assertFalse($this->breaker->canAttempt('demo.test'));
        self::assertSame(3, (int) $this->db->fetchOne(
            'SELECT consecutive_failures FROM tutor_provider_circuit WHERE provider_key = :key',
            ['key' => 'demo.test'],
        ));

        $this->breaker->reportSuccess('demo.test');
        self::assertTrue($this->breaker->canAttempt('demo.test'));
        self::assertSame(0, (int) $this->db->fetchOne(
            'SELECT consecutive_failures FROM tutor_provider_circuit WHERE provider_key = :key',
            ['key' => 'demo.test'],
        ));
    }

    public function testAfterCooldownNextFailureStartsNewSequence(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->breaker->reportFailure('temporary');
        }
        self::assertFalse($this->breaker->canAttempt('temporary'));

        // Simulate passage of time using database clock relative to its value.
        $this->db->executeStatement(
            "UPDATE tutor_provider_circuit
             SET blocked_until = NOW() - INTERVAL '1 second'
             WHERE provider_key = :key",
            ['key' => 'temporary'],
        );
        self::assertTrue($this->breaker->canAttempt('temporary'));
        $this->breaker->reportFailure('temporary');
        self::assertTrue($this->breaker->canAttempt('temporary'));
        self::assertSame(1, (int) $this->db->fetchOne(
            'SELECT consecutive_failures FROM tutor_provider_circuit WHERE provider_key = :key',
            ['key' => 'temporary'],
        ));
    }

    public function testDifferentProvidersHaveIndependentCircuits(): void
    {
        for ($i = 0; $i < 3; ++$i) {
            $this->breaker->reportFailure('provider-a');
        }
        self::assertFalse($this->breaker->canAttempt('provider-a'));
        self::assertTrue($this->breaker->canAttempt('provider-b'));
        $this->breaker->reportSuccess('provider-b');
        self::assertTrue($this->breaker->canAttempt('provider-b'));
    }

    public function testInvalidProviderKeyIsRejected(): void
    {
        foreach (['', '../private', 'PROVIDER', str_repeat('a', 65)] as $key) {
            try {
                $this->breaker->canAttempt($key);
                self::fail('Invalid key accepted.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        $this->expectException(InvalidArgumentException::class);
        $this->breaker->reportFailure('bad key');
    }
}
