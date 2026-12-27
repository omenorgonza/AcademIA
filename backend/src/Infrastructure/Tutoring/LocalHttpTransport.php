<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Tutoring;

/** Minimal JSON POST to a loopback endpoint with an absolute deadline. */
interface LocalHttpTransport
{
    /**
     * Returns the body of a 200 response, at most $maxBytes long.
     *
     * @throws LocalHttpTimeout when the deadline expires
     * @throws LocalHttpFailure on any other transport or HTTP error
     */
    public function postJson(LoopbackEndpoint $endpoint, string $path, string $body, float $timeoutSeconds, int $maxBytes): string;
}
