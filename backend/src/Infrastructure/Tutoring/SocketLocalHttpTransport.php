<?php

declare(strict_types=1);

namespace AcademIA\Infrastructure\Tutoring;

/**
 * HTTP/1.0 over a TCP socket to a LoopbackEndpoint only, so no external network.
 * HTTP/1.0 avoids chunked bodies; the whole exchange shares one absolute deadline.
 */
final readonly class SocketLocalHttpTransport implements LocalHttpTransport
{
    public function postJson(LoopbackEndpoint $endpoint, string $path, string $body, float $timeoutSeconds, int $maxBytes): string
    {
        if (preg_match('#\A/[a-z0-9/_-]{1,63}\z#D', $path) !== 1 || $timeoutSeconds <= 0 || $maxBytes < 1) {
            throw new LocalHttpFailure('Invalid local request.');
        }

        $deadline = microtime(true) + $timeoutSeconds;
        $errno = 0;
        $error = '';
        $socket = @stream_socket_client($endpoint->socketAddress(), $errno, $error, $timeoutSeconds);
        if ($socket === false) {
            throw microtime(true) >= $deadline
                ? new LocalHttpTimeout('Local model connection timed out.')
                : new LocalHttpFailure('Local model unreachable.');
        }

        try {
            $request = "POST {$path} HTTP/1.0\r\nHost: {$endpoint->hostHeader()}\r\n"
                . "Content-Type: application/json\r\nAccept: application/json\r\n"
                . 'Content-Length: ' . strlen($body) . "\r\nConnection: close\r\n\r\n" . $body;
            self::write($socket, $request, $deadline);
            $raw = self::read($socket, $deadline, $maxBytes + 8192);
        } finally {
            fclose($socket);
        }

        return self::parse($raw, $maxBytes);
    }

    /** @param resource $socket */
    private static function write($socket, string $data, float $deadline): void
    {
        while ($data !== '') {
            self::arm($socket, $deadline);
            $written = @fwrite($socket, $data);
            if (stream_get_meta_data($socket)['timed_out']) {
                throw new LocalHttpTimeout('Local model write timed out.');
            }
            if ($written === false || $written === 0) {
                throw new LocalHttpFailure('Local model write failed.');
            }
            $data = substr($data, $written);
        }
    }

    /** @param resource $socket */
    private static function read($socket, float $deadline, int $limit): string
    {
        $raw = '';
        while (!feof($socket)) {
            self::arm($socket, $deadline);
            $chunk = @fread($socket, 8192);
            if (stream_get_meta_data($socket)['timed_out']) {
                throw new LocalHttpTimeout('Local model read timed out.');
            }
            if ($chunk === false) {
                throw new LocalHttpFailure('Local model read failed.');
            }
            $raw .= $chunk;
            if (strlen($raw) > $limit) {
                throw new LocalHttpFailure('Local model response too large.');
            }
        }

        return $raw;
    }

    /** @param resource $socket */
    private static function arm($socket, float $deadline): void
    {
        $remaining = $deadline - microtime(true);
        if ($remaining <= 0) {
            throw new LocalHttpTimeout('Local model deadline exceeded.');
        }
        $seconds = (int) floor($remaining);
        stream_set_timeout($socket, $seconds, max(1, (int) (($remaining - $seconds) * 1_000_000)));
    }

    private static function parse(string $raw, int $maxBytes): string
    {
        $split = strpos($raw, "\r\n\r\n");
        if ($split === false || preg_match('#\AHTTP/1\.[01] 200 #', $raw) !== 1) {
            throw new LocalHttpFailure('Unexpected local model status.');
        }
        if (preg_match('#^transfer-encoding:#im', substr($raw, 0, $split)) === 1) {
            throw new LocalHttpFailure('Unsupported local model encoding.');
        }
        $body = substr($raw, $split + 4);
        if (strlen($body) > $maxBytes) {
            throw new LocalHttpFailure('Local model response too large.');
        }

        return $body;
    }
}
