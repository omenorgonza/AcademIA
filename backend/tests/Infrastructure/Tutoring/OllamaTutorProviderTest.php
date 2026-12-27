<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Tutoring;

use AcademIA\Infrastructure\Tutoring\LocalHttpFailure;
use AcademIA\Infrastructure\Tutoring\LocalHttpTimeout;
use AcademIA\Infrastructure\Tutoring\LoopbackEndpoint;
use AcademIA\Infrastructure\Tutoring\OllamaTutorProvider;
use AcademIA\Tutoring\OfflineDemoTutorProvider;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** SPEC-031 with an HTTP double: no socket is ever opened. */
final class OllamaTutorProviderTest extends TestCase
{
    public function testValidLocalResponseIsReturnedAndReportsSuccess(): void
    {
        $http = new FakeLocalHttp([self::ollamaBody([
            'explanation' => 'Una fracción expresa partes iguales.', 'exercise' => 'Calcula 2/4 + 1/4.', 'hint' => 'Suma numeradores.',
        ])]);
        $circuit = new FakeCircuit();
        $leases = new FakeLeases();

        $answer = $this->localProvider($http, $circuit, $leases)->explain('fractions', 'primary');

        self::assertSame(['explanation', 'exercise', 'hint', 'model'], array_keys($answer));
        self::assertSame('ollama-llama3.2-3b', $answer['model']);
        self::assertMatchesRegularExpression('/\A[a-z0-9][a-z0-9._-]{0,63}\z/D', $answer['model'], 'TutorService identifier gate.');
        self::assertSame('Calcula 2/4 + 1/4.', $answer['exercise']);
        self::assertSame(1, $circuit->successes);
        self::assertSame(0, $circuit->failures);
        self::assertSame(1, $leases->released);

        $request = json_decode($http->bodies[0], true, 8, JSON_THROW_ON_ERROR);
        self::assertSame('/api/generate', $http->paths[0]);
        self::assertSame(['model', 'prompt', 'stream', 'format', 'options'], array_keys($request));
        self::assertSame('llama3.2:3b', $request['model']);
        self::assertFalse($request['stream']);
        self::assertStringContainsString('fracciones', $request['prompt']);
    }

    public function testInvalidResponsesFallBackToOfflineAndCountAsFailures(): void
    {
        $bad = [
            'not json',
            json_encode(['done' => false, 'response' => '{}']),
            json_encode(['done' => true, 'response' => 'texto sin JSON']),
            self::ollamaBody(['explanation' => 'x', 'exercise' => 'y']),
            self::ollamaBody(['explanation' => 'x', 'exercise' => 'y', 'hint' => 'z', 'score' => '10']),
            self::ollamaBody(['explanation' => '', 'exercise' => 'y', 'hint' => 'z']),
            self::ollamaBody(['explanation' => "x\x00hidden", 'exercise' => 'y', 'hint' => 'z']),
            self::ollamaBody(['explanation' => str_repeat('a', 1001), 'exercise' => 'y', 'hint' => 'z']),
            self::ollamaBody(['explanation' => ['nested'], 'exercise' => 'y', 'hint' => 'z']),
            self::ollamaBody(['explanation' => 'x', 'exercise' => 'y', 'hint' => 'z'], ['remote_model' => 'gpt-oss:120b']),
            self::ollamaBody(['explanation' => 'x', 'exercise' => 'y', 'hint' => 'z'], ['remote_host' => 'https://ollama.example.invalid']),
        ];
        $offline = (new OfflineDemoTutorProvider())->explain('equations', 'secondary');
        foreach ($bad as $body) {
            $circuit = new FakeCircuit();
            $leases = new FakeLeases();
            $answer = $this->localProvider(new FakeLocalHttp([$body]), $circuit, $leases)->explain('equations', 'secondary');

            self::assertSame($offline, $answer);
            self::assertSame(1, $circuit->failures);
            self::assertSame(1, $leases->released);
        }
    }

    public function testTimeoutsOpenTheCircuitAndStopFurtherCalls(): void
    {
        $http = new FakeLocalHttp([new LocalHttpTimeout('t'), new LocalHttpTimeout('t'), new LocalHttpTimeout('t')]);
        $circuit = new FakeCircuit();
        $leases = new FakeLeases();
        $provider = $this->localProvider($http, $circuit, $leases);

        for ($i = 0; $i < 3; ++$i) {
            self::assertSame('offline-demo-v1', $provider->explain('reading', 'primary')['model']);
        }
        self::assertFalse($circuit->canAttempt(OllamaTutorProvider::PROVIDER_KEY));

        // Open circuit: the transport is not touched and the offline answer is used.
        self::assertSame('offline-demo-v1', $provider->explain('reading', 'primary')['model']);
        self::assertCount(3, $http->paths);
        self::assertSame(3, $leases->acquired);
        self::assertSame(3, $leases->released);
    }

    public function testConnectionFailureFallsBack(): void
    {
        $circuit = new FakeCircuit();
        $answer = $this->localProvider(new FakeLocalHttp([new LocalHttpFailure('down')]), $circuit, new FakeLeases())
            ->explain('reading', 'secondary');

        self::assertSame('offline-demo-v1', $answer['model']);
        self::assertSame(1, $circuit->failures);
    }

    public function testDeniedLeaseSkipsTransport(): void
    {
        $http = new FakeLocalHttp([]);
        $answer = $this->localProvider($http, new FakeCircuit(), new FakeLeases(false))->explain('fractions', 'secondary');

        self::assertSame('offline-demo-v1', $answer['model']);
        self::assertSame([], $http->paths);
    }

    public function testHalfOpenProbeIsResolvedWithItsExactLease(): void
    {
        $circuit = new FakeCircuit();
        $leases = new FakeLeases();
        $probes = new FakeProbes(true);
        $provider = new OllamaTutorProvider(
            'http://127.0.0.1:11434', 'llama3.2', new FakeLocalHttp([new LocalHttpTimeout('t')]),
            $circuit, $leases, $probes, new OfflineDemoTutorProvider(),
        );

        $provider->explain('fractions', 'primary');

        self::assertSame([[OllamaTutorProvider::PROVIDER_KEY, $leases->lastId, false]], $probes->calls);
        self::assertSame(0, $circuit->failures, 'A resolved probe must not also send generic feedback.');
    }

    public function testRejectsNonLocalUrls(): void
    {
        foreach ([
            'https://127.0.0.1:11434', 'http://localhost:11434', 'http://10.0.0.5:11434',
            'http://api.example.invalid', 'http://127.0.0.1.example.invalid', 'http://user@127.0.0.1:11434',
            'http://127.0.0.1:11434/api', 'http://127.0.0.1:99999', "http://127.0.0.1:11434\r\nX: y",
            'http://127.0.0.2:11434', 'file:///etc/passwd', '',
        ] as $url) {
            try {
                $this->localProvider(new FakeLocalHttp([]), new FakeCircuit(), new FakeLeases(), $url);
                self::fail('Non-local URL accepted: ' . $url);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }

        self::assertSame('tcp://[::1]:8080', LoopbackEndpoint::fromUrl('http://[::1]:8080/')->socketAddress());
        self::assertSame('tcp://127.0.0.1:11434', LoopbackEndpoint::fromUrl('http://127.0.0.1')->socketAddress());
    }

    public function testRejectsUnsafeModelNamesAndOutOfVocabularyInput(): void
    {
        foreach ([
            '', 'Llama', 'model with spaces', '../model', str_repeat('a', 60),
            'gpt-oss:120b-cloud', 'qwen3-coder:480b-cloud', 'glm-4.6:cloud', 'cloud-model', 'user/model',
        ] as $model) {
            try {
                new OllamaTutorProvider('http://127.0.0.1:11434', $model, new FakeLocalHttp([]), new FakeCircuit(),
                    new FakeLeases(), new FakeProbes(false), new OfflineDemoTutorProvider());
                self::fail('Unsafe model accepted: ' . $model);
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->localProvider(new FakeLocalHttp([]), new FakeCircuit(), new FakeLeases())->explain('history', 'primary');
    }

    private function localProvider(FakeLocalHttp $http, FakeCircuit $circuit, FakeLeases $leases, string $url = 'http://127.0.0.1:11434'): OllamaTutorProvider
    {
        return new OllamaTutorProvider($url, 'llama3.2:3b', $http, $circuit, $leases, new FakeProbes(false), new OfflineDemoTutorProvider());
    }

    private static function ollamaBody(array $answer, array $extra = []): string
    {
        return json_encode(['model' => 'llama3.2:3b', 'response' => json_encode($answer), 'done' => true] + $extra, JSON_THROW_ON_ERROR);
    }
}
