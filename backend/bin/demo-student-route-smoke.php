<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use AcademIA\Kernel;
use Symfony\Component\HttpFoundation\Request;

$kernel = new Kernel('test', false);
$kernel->boot();
$router = $kernel->getContainer()->get('router');
$family = '00000000-0000-4000-8000-000000000713';
$student = '2001c9ff-001d-4b5a-b4dd-7713d880123a';

foreach ([
    ['GET', "/api/families/$family/demo-students", 'api_list_demo_students'],
    ['POST', "/api/families/$family/demo-students", 'api_list_demo_students'],
    ['DELETE', "/api/families/$family/demo-students/$student", 'api_delete_demo_student'],
    // SPEC-032: export (read, logged) and erasure (CSRF mutation) of all the student's data.
    ['GET', "/api/families/$family/demo-students/$student/export", 'api_demo_student_export'],
    ['POST', "/api/families/$family/demo-students/$student/erasure", 'api_demo_student_erasure'],
] as [$method, $path, $expected]) {
    $matched = $router->matchRequest(Request::create($path, $method));
    if (($matched['_route'] ?? '') !== $expected) {
        throw new RuntimeException("Wrong route for $method $path");
    }
    echo "$method route $expected OK\n";
}
$kernel->shutdown();
