<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Tutoring;

use InvalidArgumentException;

/**
 * Plain-HTTP base URL restricted to a literal loopback IP (127.0.0.1 or [::1]).
 * Host names such as "localhost" are rejected: DNS or /etc/hosts could redirect them.
 */
final readonly class LoopbackEndpoint
{
    private const PATTERN = '#\Ahttp://(127\.0\.0\.1|\[::1\])(?::([0-9]{1,5}))?/?\z#D';

    private function __construct(private string $host, private int $port)
    {
    }

    public static function fromUrl(string $url): self
    {
        if (preg_match(self::PATTERN, $url, $match) !== 1) {
            throw new InvalidArgumentException('Local tutor URL must be http://127.0.0.1 or http://[::1].');
        }

        $port = isset($match[2]) ? (int) $match[2] : 11434;
        if ($port < 1 || $port > 65535) {
            throw new InvalidArgumentException('Invalid local tutor port.');
        }

        return new self($match[1], $port);
    }

    public function socketAddress(): string
    {
        return sprintf('tcp://%s:%d', $this->host, $this->port);
    }

    public function hostHeader(): string
    {
        return sprintf('%s:%d', $this->host, $this->port);
    }
}
