<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Tutoring;

use AcademIA\Tutoring\OfflineDemoTutorProvider;
use AcademIA\Tutoring\TutorCircuitBreaker;
use AcademIA\Tutoring\TutorProvider;
use AcademIA\Tutoring\TutorProviderLease;
use AcademIA\Tutoring\TutorProviderProbeOutcome;
use InvalidArgumentException;
use JsonException;

/**
 * SPEC-031: tutor backed by a local Ollama model on a loopback IP; no third parties.
 * Circuit, lease and probe gates apply; any failure falls back to the offline samples.
 */
final readonly class OllamaTutorProvider implements TutorProvider
{
    public const PROVIDER_KEY = 'ollama-local';
    private const MAX_BYTES = 65536;
    private const TOPICS = ['fractions' => 'fracciones', 'equations' => 'ecuaciones', 'reading' => 'comprensión lectora'];
    private const LEVELS = ['primary' => 'Educación Primaria', 'secondary' => 'Educación Secundaria'];

    private LoopbackEndpoint $endpoint;
    private string $label;

    public function __construct(
        string $baseUrl,
        private string $model,
        private LocalHttpTransport $transport,
        private TutorCircuitBreaker $circuit,
        private TutorProviderLease $leases,
        private TutorProviderProbeOutcome $probes,
        private OfflineDemoTutorProvider $fallback,
        private float $timeoutSeconds = 8.0,
    ) {
        $this->endpoint = LoopbackEndpoint::fromUrl($baseUrl);
        // "cloud" models (e.g. gpt-oss:120b-cloud) make Ollama forward the prompt to a third party.
        if (preg_match('/\A[a-z0-9][a-z0-9._:-]{0,48}\z/D', $model) !== 1 || str_contains($model, 'cloud')) {
            throw new InvalidArgumentException('Invalid local model name.');
        }
        if ($timeoutSeconds <= 0 || $timeoutSeconds > 30) {
            throw new InvalidArgumentException('Local model timeout must be within (0, 30] seconds.');
        }
        $this->label = 'ollama-' . strtr($model, ':', '-');
    }

    public function explain(string $topic, string $level): array
    {
        if (!isset(self::TOPICS[$topic], self::LEVELS[$level])) {
            throw new InvalidArgumentException('Invalid educational request.');
        }
        if (!$this->circuit->canAttempt(self::PROVIDER_KEY)) {
            return $this->fallback->explain($topic, $level);
        }

        $leaseId = self::uuid();
        if (!$this->leases->acquire(self::PROVIDER_KEY, $leaseId)) {
            return $this->fallback->explain($topic, $level);
        }

        try {
            $answer = $this->ask($topic, $level);
            $this->feedback($leaseId, $answer !== null);
        } catch (LocalHttpFailure) {
            $answer = null;
            $this->feedback($leaseId, false);
        } finally {
            $this->leases->release(self::PROVIDER_KEY, $leaseId);
        }

        return $answer ?? $this->fallback->explain($topic, $level);
    }

    /** @return array{explanation:string,exercise:string,hint:string,model:string}|null */
    private function ask(string $topic, string $level): ?array
    {
        // Closed vocabulary only: no names, free text or identifiers reach the model.
        $prompt = sprintf(
            'Eres un tutor escolar. Tema: %s. Nivel: %s. Responde en español solo con un objeto JSON '
            . 'con las claves "explanation", "exercise" y "hint", cada una de menos de 600 caracteres.',
            self::TOPICS[$topic],
            self::LEVELS[$level],
        );
        $body = json_encode([
            'model' => $this->model, 'prompt' => $prompt, 'stream' => false, 'format' => 'json',
            'options' => ['temperature' => 0.2, 'num_predict' => 400],
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        $raw = $this->transport->postJson($this->endpoint, '/api/generate', $body, $this->timeoutSeconds, self::MAX_BYTES);

        try {
            $outer = json_decode($raw, true, 8, JSON_THROW_ON_ERROR);
            // Ollama adds remote_* fields when a model was served remotely: never accept those.
            if (!is_array($outer) || ($outer['done'] ?? null) !== true || !is_string($outer['response'] ?? null)
                || array_key_exists('remote_model', $outer) || array_key_exists('remote_host', $outer)) {
                return null;
            }
            $inner = json_decode($outer['response'], true, 2, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (!is_array($inner) || count($inner) !== 3) {
            return null;
        }
        $result = [];
        foreach (['explanation', 'exercise', 'hint'] as $key) {
            if (!self::isSafeText($inner[$key] ?? null)) {
                return null;
            }
            $result[$key] = trim($inner[$key]);
        }
        $result['model'] = $this->label;

        return $result;
    }

    private function feedback(string $leaseId, bool $success): void
    {
        // A half-open probe is resolved only with its exact lease; otherwise plain feedback.
        if ($this->probes->resolve(self::PROVIDER_KEY, $leaseId, $success)) {
            return;
        }
        if ($success) {
            $this->circuit->reportSuccess(self::PROVIDER_KEY);
        } else {
            $this->circuit->reportFailure(self::PROVIDER_KEY);
        }
    }

    private static function isSafeText(mixed $value): bool
    {
        return is_string($value)
            && mb_check_encoding($value, 'UTF-8')
            && trim($value) !== ''
            && mb_strlen($value) <= 1000
            && preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value) !== 1;
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
