<?php
declare(strict_types=1);
use AcademIA\Kernel;
use Symfony\Component\HttpFoundation\Request;
require dirname(__DIR__).'/vendor/autoload.php';
$request = Request::createFromGlobals();
$kernel = new Kernel($_SERVER['APP_ENV'] ?? 'dev', ($_SERVER['APP_DEBUG'] ?? '0') === '1');
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
