<?php

declare(strict_types=1);

// SPEC-035 router for `php -S`: an access gate in front of React (dist) and the Symfony API.
// Only launched by scripts/demo-protected.sh, which validates the configuration first.

$deny = static function (int $status, string $message): bool {
    http_response_code($status);
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: text/plain; charset=utf-8');
    if ($status === 401) {
        header('WWW-Authenticate: Basic realm="AcademIA demo", charset="UTF-8"');
    }
    echo $message . "\n";

    return true;
};

$expected = (string) getenv('ACADEMIA_DEMO_GATE_PASSWORD');
if (getenv('ACADEMIA_DEMO_GATE') !== 'off') {
    if (strlen($expected) < 20) {
        return $deny(503, 'Demo gate misconfigured.');
    }
    $given = $_SERVER['PHP_AUTH_PW'] ?? null;
    $header = (string) ($_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if ($given === null && str_starts_with($header, 'Basic ')) {
        $decoded = base64_decode(substr($header, 6), true);
        $given = is_string($decoded) && str_contains($decoded, ':') ? explode(':', $decoded, 2)[1] : null;
    }
    if (!is_string($given) || !hash_equals($expected, $given)) {
        return $deny(401, 'Demo access gate: credentials required.');
    }
}
// The gate credential must never reach the application.
unset($_SERVER['PHP_AUTH_USER'], $_SERVER['PHP_AUTH_PW'], $_SERVER['HTTP_AUTHORIZATION'], $_SERVER['ACADEMIA_DEMO_GATE_PASSWORD']);

$path = rawurldecode((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH));
if (str_contains($path, "\0")) {
    return $deny(400, 'Invalid path.');
}
if ($path === '/api' || str_starts_with($path, '/api/')) {
    $front = dirname(__DIR__) . '/public/index.php';
    $_SERVER['SCRIPT_FILENAME'] = $front;
    $_SERVER['SCRIPT_NAME'] = $_SERVER['PHP_SELF'] = '/index.php';
    require $front;

    return true;
}

$dist = realpath(dirname(__DIR__, 2) . '/frontend/dist');
if ($dist === false || !is_file($dist . '/index.html')) {
    return $deny(503, 'Frontend not built: run npm run build in frontend/.');
}
$file = realpath($dist . $path);
if ($file === false || !is_file($file) || !str_starts_with($file, $dist . DIRECTORY_SEPARATOR)) {
    $file = $dist . '/index.html';
}
$types = [
    'html' => 'text/html; charset=utf-8', 'js' => 'text/javascript', 'css' => 'text/css',
    'svg' => 'image/svg+xml', 'png' => 'image/png', 'ico' => 'image/x-icon', 'json' => 'application/json',
    'woff2' => 'font/woff2', 'webmanifest' => 'application/manifest+json',
];
header('Content-Type: ' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header('X-Frame-Options: DENY');
// SPEC-036: the built bundle has no inline scripts and talks only to its own origin.
header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'none'; "
    . "form-action 'self'; frame-ancestors 'none'");
readfile($file);

return true;
