<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Tutoring;

use AcademIA\Infrastructure\Tutoring\OllamaTutorProvider;
use AcademIA\Infrastructure\Tutoring\TutorProviderSelector;
use AcademIA\Tutoring\OfflineDemoTutorProvider;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class TutorProviderSelectorTest extends TestCase
{
    public function testOfflineIsTheDefault(): void
    {
        self::assertInstanceOf(OfflineDemoTutorProvider::class, $this->selector()->choose('test', false, false, false));
        self::assertInstanceOf(OfflineDemoTutorProvider::class, $this->selector()->choose('dev', 'offline', false, false));
    }

    public function testProductionNeverUsesTheLocalModel(): void
    {
        foreach (['prod', 'staging', false] as $env) {
            self::assertInstanceOf(OfflineDemoTutorProvider::class,
                $this->selector()->choose($env, 'ollama-local', 'http://127.0.0.1:11434', 'llama3.2'));
        }
    }

    public function testLocalModelInDevTestWithDefaults(): void
    {
        self::assertInstanceOf(OllamaTutorProvider::class, $this->selector()->choose('dev', 'ollama-local', false, false));
        self::assertInstanceOf(OllamaTutorProvider::class,
            $this->selector()->choose('test', 'ollama-local', 'http://[::1]:11434', 'qwen2.5:3b'));
    }

    public function testRejectsRemoteUrlsAndUnknownProviders(): void
    {
        try {
            $this->selector()->choose('dev', 'ollama-local', 'http://ollama.example.invalid:11434', false);
            self::fail('Remote URL accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        try {
            $this->selector()->choose('dev', 'ollama-local', false, 'gpt-oss:120b-cloud');
            self::fail('Ollama cloud model accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }

        $this->expectException(InvalidArgumentException::class);
        $this->selector()->choose('dev', 'remote-llm', false, false);
    }

    private function selector(): TutorProviderSelector
    {
        return new TutorProviderSelector(new OfflineDemoTutorProvider(), new FakeLocalHttp([]), new FakeCircuit(),
            new FakeLeases(), new FakeProbes(false));
    }
}
