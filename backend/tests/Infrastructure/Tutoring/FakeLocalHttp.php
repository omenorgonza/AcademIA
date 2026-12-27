<?php

declare(strict_types=1);

namespace AcademIA\Tests\Infrastructure\Tutoring;

use AcademIA\Infrastructure\Tutoring\LocalHttpFailure;
use AcademIA\Infrastructure\Tutoring\LocalHttpTransport;
use AcademIA\Infrastructure\Tutoring\LoopbackEndpoint;

/** HTTP double: replays scripted bodies or failures and never opens a socket. */
final class FakeLocalHttp implements LocalHttpTransport
{
    /** @var list<string> */
    public array $paths = [];
    /** @var list<string> */
    public array $bodies = [];

    /** @param list<string|LocalHttpFailure> $replies */
    public function __construct(private array $replies)
    {
    }

    public function postJson(LoopbackEndpoint $endpoint, string $path, string $body, float $timeoutSeconds, int $maxBytes): string
    {
        $this->paths[] = $path;
        $this->bodies[] = $body;
        $reply = array_shift($this->replies) ?? throw new \LogicException('Unexpected HTTP call.');
        if ($reply instanceof LocalHttpFailure) {
            throw $reply;
        }

        return $reply;
    }
}
