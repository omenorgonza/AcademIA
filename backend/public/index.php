<?php

declare(strict_types=1);

use AcademIA\Infrastructure\Runtime\RuntimeEnvironment;
use AcademIA\Kernel;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__) . '/vendor/autoload.php';

// SPEC-038: without APP_ENV the app runs as prod; an unsafe prod refuses to start.
$_SERVER = RuntimeEnvironment::withProcessVariables($_SERVER, $_ENV, getenv());
(new Dotenv())->bootEnv(dirname(__DIR__) . '/.env', 'prod');
try {
    $runtime = RuntimeEnvironment::resolve($_SERVER + $_ENV, getenv());
} catch (RuntimeException $refused) {
    error_log('AcademIA refused to start: ' . $refused->getMessage());
    http_response_code(503);
    exit(1);
}

$request = Request::createFromGlobals();
$kernel = new Kernel($runtime->environment, $runtime->debug);
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
