<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Tutoring;

use AcademIA\Tutoring\OfflineDemoTutorProvider;
use AcademIA\Tutoring\TutorCircuitBreaker;
use AcademIA\Tutoring\TutorProvider;
use AcademIA\Tutoring\TutorProviderLease;
use AcademIA\Tutoring\TutorProviderProbeOutcome;
use InvalidArgumentException;

/**
 * Deployment switch, off by default: offline unless ACADEMIA_TUTOR_PROVIDER=ollama-local
 * in dev/test. Production always gets the offline provider.
 */
final readonly class TutorProviderSelector
{
    public const DEFAULT_URL = 'http://127.0.0.1:11434';
    public const DEFAULT_MODEL = 'llama3.2';

    public function __construct(
        private OfflineDemoTutorProvider $offline,
        private LocalHttpTransport $transport,
        private TutorCircuitBreaker $circuit,
        private TutorProviderLease $leases,
        private TutorProviderProbeOutcome $probes,
    ) {
    }

    public function select(): TutorProvider
    {
        return $this->choose(
            getenv('APP_ENV'),
            getenv('ACADEMIA_TUTOR_PROVIDER'),
            getenv('ACADEMIA_OLLAMA_URL'),
            getenv('ACADEMIA_OLLAMA_MODEL'),
        );
    }

    public function choose(string|false $appEnv, string|false $provider, string|false $url, string|false $model): TutorProvider
    {
        if ($provider === false || $provider === '' || $provider === 'offline'
            || !in_array($appEnv, ['dev', 'test'], true)) {
            return $this->offline;
        }
        if ($provider !== OllamaTutorProvider::PROVIDER_KEY) {
            throw new InvalidArgumentException('Unknown ACADEMIA_TUTOR_PROVIDER value.');
        }

        return new OllamaTutorProvider(
            $url === false || $url === '' ? self::DEFAULT_URL : $url,
            $model === false || $model === '' ? self::DEFAULT_MODEL : $model,
            $this->transport,
            $this->circuit,
            $this->leases,
            $this->probes,
            $this->offline,
        );
    }
}
