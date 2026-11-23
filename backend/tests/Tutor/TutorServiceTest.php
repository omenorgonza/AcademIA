<?php

declare(strict_types=1);

namespace AcademIA\Tests\Tutor;

use AcademIA\Tutor\SyntheticTutorProvider;
use AcademIA\Tutor\TutorProvider;
use AcademIA\Tutor\TutorService;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TutorServiceTest extends TestCase
{
    public function testSyntheticProviderProducesBoundedResponse(): void
    {
        $result = (new TutorService(new SyntheticTutorProvider()))->respond('fractions', 'practice', true, true);
        self::assertSame('fractions', $result['topic']);
        self::assertSame('practice', $result['mode']);
        self::assertTrue($result['synthetic']);
        self::assertNotSame('', $result['answer']);
    }

    public function testPilotIsFailClosed(): void
    {
        $tutor = new TutorService(new SyntheticTutorProvider());
        foreach ([[false, true], [true, false]] as [$synthetic, $enabled]) {
            try {
                $tutor->respond('fractions', 'explain', $synthetic, $enabled);
                self::fail('Expected pilot to be disabled.');
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }

    public function testUnknownTopicsAndModesAreRejectedBeforeProviderCall(): void
    {
        $provider = new class implements TutorProvider {
            public function generate(string $instruction, int $maxOutputTokens, int $timeoutSeconds): string
            {
                throw new RuntimeException('Provider must not be invoked.');
            }
        };
        foreach ([['unknown', 'explain'], ['fractions', 'unknown']] as [$topic, $mode]) {
            try {
                (new TutorService($provider))->respond($topic, $mode, true, true);
                self::fail('Expected validation failure.');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
    }

    public function testProviderReceivesOnlyServerOwnedPromptAndLimits(): void
    {
        $provider = new class implements TutorProvider {
            public function generate(string $instruction, int $maxOutputTokens, int $timeoutSeconds): string
            {
                TestCase::assertStringContainsString('fracciones', $instruction);
                TestCase::assertSame(256, $maxOutputTokens);
                TestCase::assertSame(8, $timeoutSeconds);
                return 'Ejemplo seguro.';
            }
        };
        self::assertSame('Ejemplo seguro.', (new TutorService($provider))->respond(
            'fractions', 'explain', true, true,
        )['answer']);
    }

    public function testEmptyOrOversizedProviderResponseIsRejected(): void
    {
        foreach (['', str_repeat('a', 1501)] as $answer) {
            $provider = new class($answer) implements TutorProvider {
                public function __construct(private string $answer) {}
                public function generate(string $instruction, int $maxOutputTokens, int $timeoutSeconds): string
                {
                    return $this->answer;
                }
            };
            try {
                (new TutorService($provider))->respond('fractions', 'explain', true, true);
                self::fail('Expected invalid response.');
            } catch (RuntimeException) {
                self::assertTrue(true);
            }
        }
    }
}
