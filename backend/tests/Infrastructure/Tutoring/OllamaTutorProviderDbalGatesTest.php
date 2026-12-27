<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Tutoring;

use AcademIA\Infrastructure\Persistence\ConnectionFactory;
use AcademIA\Infrastructure\Persistence\DbalTutorCircuitBreaker;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderLease;
use AcademIA\Infrastructure\Persistence\DbalTutorProviderProbeOutcome;
use AcademIA\Infrastructure\Tutoring\LocalHttpTimeout;
use AcademIA\Infrastructure\Tutoring\OllamaTutorProvider;
use AcademIA\Tutoring\OfflineDemoTutorProvider;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;

/** SPEC-031 with the real SPEC-022 PostgreSQL gates and an HTTP double (no network). */
final class OllamaTutorProviderDbalGatesTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        $url = getenv('DATABASE_URL');
        if (!is_string($url) || $url === '') {
            self::markTestSkipped('Integration database not configured.');
        }

        $this->db = ConnectionFactory::create($url);
        $this->db->beginTransaction();
        if ($this->db->fetchOne('SELECT 1 FROM tutor_provider_circuit WHERE provider_key = :key', ['key' => OllamaTutorProvider::PROVIDER_KEY]) !== false) {
            self::markTestSkipped('Provider circuit already has state in this database.');
        }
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

    public function testTimeoutsOpenThePersistentCircuitAndAProbeClosesIt(): void
    {
        $valid = json_encode(['done' => true, 'response' => json_encode([
            'explanation' => 'Una igualdad tiene el mismo valor a ambos lados.', 'exercise' => 'Resuelve x + 2 = 5.', 'hint' => 'Resta 2.',
        ])]);
        $http = new FakeLocalHttp([new LocalHttpTimeout('t'), new LocalHttpTimeout('t'), new LocalHttpTimeout('t'), $valid]);
        $provider = $this->gatedProvider($http);

        for ($i = 0; $i < 3; ++$i) {
            self::assertSame('offline-demo-v1', $provider->explain('equations', 'primary')['model']);
        }
        self::assertSame('offline-demo-v1', $provider->explain('equations', 'primary')['model']);
        self::assertCount(3, $http->paths, 'An open circuit must not reach the local model.');
        self::assertSame(0, (int) $this->db->fetchOne(
            "SELECT count(*) FROM tutor_provider_lease WHERE provider_key = :key AND state = 'active'",
            ['key' => OllamaTutorProvider::PROVIDER_KEY],
        ));

        // Simulate the cooldown; the next call is the half-open probe and closes the circuit.
        $this->db->executeStatement(
            "UPDATE tutor_provider_circuit SET blocked_until = NOW() - INTERVAL '1 second' WHERE provider_key = :key",
            ['key' => OllamaTutorProvider::PROVIDER_KEY],
        );
        self::assertSame('ollama-llama3.2', $provider->explain('equations', 'primary')['model']);
        $circuit = $this->db->fetchAssociative(
            'SELECT consecutive_failures, blocked_until, probe_lease_id FROM tutor_provider_circuit WHERE provider_key = :key',
            ['key' => OllamaTutorProvider::PROVIDER_KEY],
        );
        self::assertSame(0, (int) $circuit['consecutive_failures']);
        self::assertNull($circuit['blocked_until']);
        self::assertNull($circuit['probe_lease_id']);
    }

    private function gatedProvider(FakeLocalHttp $http): OllamaTutorProvider
    {
        return new OllamaTutorProvider(
            'http://127.0.0.1:11434', 'llama3.2', $http,
            new DbalTutorCircuitBreaker($this->db), new DbalTutorProviderLease($this->db),
            new DbalTutorProviderProbeOutcome($this->db), new OfflineDemoTutorProvider(),
        );
    }
}
