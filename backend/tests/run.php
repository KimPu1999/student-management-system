<?php
declare(strict_types=1);

/* Smoke-test the real Laravel HTTP kernel without binding a port or writing
 * business data. Database-dependent routes are checked for safe responses. */
error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

$app = require $root . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

$cases = [
    ['/api/v1/health', 'GET', [], [200]],
    ['/api/v1/readiness', 'GET', [], [200, 503]],
    ['/api/v1/config/public', 'GET', [], [200]],
    ['/api/v1/analytics/executive', 'GET', [], [401]],
    ['/api/v1/auth/login', 'POST', [], [422]],
    ['/api/v1/auth/login', 'POST', ['email' => 'not-an-account@example.com', 'password' => '1234567890123'], [422]],
    ['/api/v1/auth/token', 'POST', [], [422]],
    ['/api/v1/public/contact', 'POST', [], [422]],
];

$failures = 0;
foreach ($cases as [$path, $method, $payload, $expectedStatuses]) {
    $request = \Illuminate\Http\Request::create(
        'http://localhost' . $path,
        $method,
        $method === 'GET' ? [] : $payload,
        [],
        [],
        [
            'HTTP_ACCEPT' => 'application/json',
            'CONTENT_TYPE' => 'application/json',
        ],
    );

    $response = $kernel->handle($request);
    $status = $response->getStatusCode();
    $decoded = json_decode($response->getContent(), true);
    $headersOk = $response->headers->has('X-Request-Id')
        && $response->headers->get('X-Content-Type-Options') === 'nosniff'
        && $response->headers->get('X-Frame-Options') === 'DENY';
    $ok = in_array($status, $expectedStatuses, true) && is_array($decoded) && $headersOk;

    echo ($ok ? 'PASS ' : 'FAIL ') . $path . " (HTTP $status)\n";
    if (!$ok) {
        $failures++;
    }

    $kernel->terminate($request, $response);
}

exit($failures === 0 ? 0 : 1);
