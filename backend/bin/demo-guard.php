<?php

declare(strict_types=1);

// SPEC-035: refuses an insecure protected-demo configuration or non-fictional data.
// Usage: php bin/demo-guard.php config|data. Prints only reasons and counts, never values.

use AcademIA\Infrastructure\Persistence\ConnectionFactory;

$mode = $argv[1] ?? '';
if ($argc !== 2 || !in_array($mode, ['config', 'data'], true)) {
    fwrite(STDERR, "Usage: php bin/demo-guard.php config|data\n");
    exit(2);
}

$env = static fn (string $name): string => (string) getenv($name);
$problems = [];
$url = $env('DATABASE_URL');
$dbHost = parse_url($url, PHP_URL_HOST);
// A restore is screened in its staging database before replacing academia_dev.
$databases = $mode === 'data' ? ['/academia_dev', '/academia_restore'] : ['/academia_dev'];
if ($env('APP_ENV') !== 'dev' || !in_array(parse_url($url, PHP_URL_PATH), $databases, true)
    || !in_array($dbHost, ['127.0.0.1', 'localhost'], true)) {
    $problems[] = 'the demo needs APP_ENV=dev and its own loopback academia_dev database';
}

if ($mode === 'config') {
    // Values already public in the repository can never protect anything.
    $known = ['development-secret-only-do-not-use-in-production', 'Guardian-E2E-password-123',
        'Student-E2E-password-123', 'Second-Guardian-E2E-123', 'Synthetic-Bootstrap-Password-123'];
    $bind = $env('ACADEMIA_DEMO_BIND');
    $gate = $env('ACADEMIA_DEMO_GATE');
    $gatePassword = $env('ACADEMIA_DEMO_GATE_PASSWORD');
    $loopback = in_array($bind, ['127.0.0.1', '::1'], true);
    if (filter_var($bind, FILTER_VALIDATE_IP) === false) {
        $problems[] = 'ACADEMIA_DEMO_BIND must be an IP address';
    }
    if (!in_array($gate, ['on', 'off'], true)) {
        $problems[] = 'ACADEMIA_DEMO_GATE must be on or off';
    }
    if ($gate === 'off' && !$loopback) {
        $problems[] = 'a non-loopback port without the access gate would be public and unprotected';
    }
    // SPEC-042: Basic Auth outside loopback must travel over TLS.
    $tls = $env('ACADEMIA_DEMO_TLS');
    if (!in_array($tls, ['auto', 'on', 'off'], true)) {
        $problems[] = 'ACADEMIA_DEMO_TLS must be auto, on or off';
    }
    if ($tls === 'off' && !$loopback) {
        $problems[] = 'a non-loopback port needs TLS (ACADEMIA_DEMO_TLS=auto or on)';
    }
    if ($gate === 'on' && (preg_match('/^[!#-\[\]-~]{20,128}$/D', $gatePassword) !== 1
        || in_array($gatePassword, $known, true))) {
        $problems[] = 'the gate password must be private: 20-128 printable chars, no spaces, quotes or backslashes';
    }
    if (strlen($env('APP_SECRET')) < 32 || in_array($env('APP_SECRET'), $known, true)) {
        $problems[] = 'APP_SECRET must be a private random value';
    }
    if ($env('ACADEMIA_ACADEMIC_KEYS_JSON') !== '') {
        $problems[] = 'real academic encryption keys are not allowed in the synthetic demo';
    }
    if (!in_array($env('ACADEMIA_TUTOR_PROVIDER'), ['', 'offline'], true)) {
        $problems[] = 'only the offline demo tutor is allowed';
    }
}

if ($mode === 'data' && $problems === []) {
    require dirname(__DIR__) . '/vendor/autoload.php';
    $db = ConnectionFactory::create($url);
    $email = "'^[a-z0-9._+-]+@([a-z0-9-]+\\.)*example\\.invalid$'";
    $checks = [
        'accounts outside example.invalid' => "SELECT count(*) FROM app_user WHERE email !~* $email",
        'invitations outside example.invalid' => "SELECT count(*) FROM guardian_invitation WHERE invited_email !~* $email",
        'student profiles not named Demo N' =>
            "SELECT count(*) FROM student_profile WHERE display_name !~ '^Demo [1-9][0-9]{0,2}$'",
    ];
    foreach ($checks as $label => $sql) {
        $count = (int) $db->fetchOne($sql);
        if ($count > 0) {
            $problems[] = sprintf('%d %s (data does not look fictional)', $count, $label);
        }
    }
}

foreach ($problems as $problem) {
    fwrite(STDERR, "DEMO REFUSED: $problem.\n");
}
if ($problems !== []) {
    exit(1);
}
fwrite(STDOUT, "Demo $mode check passed.\n");
