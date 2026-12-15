<?php
declare(strict_types=1);

/* Opt-in acceptance test for platform-admin recovery and tenant onboarding.
 * Run only against a disposable PostgreSQL database:
 * EDUCORE_PLATFORM_EMAIL=... EDUCORE_PLATFORM_PASSWORD=... php backend/tests/platform-recovery.php
 */
error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);

foreach (['EDUCORE_PLATFORM_EMAIL', 'EDUCORE_PLATFORM_PASSWORD'] as $name) {
    if (getenv($name) === false || getenv($name) === '') {
        echo "SKIP platform recovery acceptance: set EDUCORE_PLATFORM_EMAIL and EDUCORE_PLATFORM_PASSWORD.\n";
        exit(0);
    }
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

function platformCall($kernel, string $path, string $method, array $payload = [], array $headers = []): array
{
    global $app;
    if ($app->bound('auth')) $app->make('auth')->forgetGuards();
    $server = [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        'REMOTE_ADDR' => '198.51.100.241',
    ];
    foreach ($headers as $key => $value) $server['HTTP_' . strtoupper(str_replace('-', '_', $key))] = $value;
    $request = \Illuminate\Http\Request::create('http://localhost' . $path, $method, $payload, [], [], $server);
    $response = $kernel->handle($request);
    $body = json_decode((string) $response->getContent(), true) ?: [];
    $kernel->terminate($request, $response);
    return [$response->getStatusCode(), $body];
}

function platformExpect(array $result, array $statuses, string $label): array
{
    [$status, $body] = $result;
    if (!in_array($status, $statuses, true)) {
        fwrite(STDERR, "FAIL {$label}: HTTP {$status} " . json_encode($body) . "\n");
        exit(1);
    }
    echo "PASS {$label} (HTTP {$status})\n";
    return $body;
}

$login = platformExpect(platformCall($kernel, '/api/v1/auth/token', 'POST', [
    'email' => getenv('EDUCORE_PLATFORM_EMAIL'),
    'password' => getenv('EDUCORE_PLATFORM_PASSWORD'),
    'device_name' => 'platform-recovery-test',
]), [200], 'platform token login');
$token = $login['data']['token'] ?? '';
if ($token === '') exit("FAIL platform token login did not return a bearer token.\n");
$headers = ['Authorization' => 'Bearer ' . $token];

$me = platformExpect(platformCall($kernel, '/api/v1/auth/me', 'GET', [], $headers), [200], 'platform role metadata');
if (($me['data']['is_platform_admin'] ?? false) !== true || !in_array('platform-super-admin', $me['data']['platform_roles'] ?? [], true)) {
    exit("FAIL platform role metadata did not identify a platform administrator.\n");
}
platformExpect(platformCall($kernel, '/api/v1/platform/overview', 'GET', [], $headers), [200], 'platform overview');
platformExpect(platformCall($kernel, '/api/v1/platform/modules', 'GET', [], $headers), [200], 'platform module catalog');
platformExpect(platformCall($kernel, '/api/v1/platform/tenants', 'GET', [], $headers), [200], 'platform tenant list');

$suffix = strtolower(bin2hex(random_bytes(5)));
$created = platformExpect(platformCall($kernel, '/api/v1/platform/tenants', 'POST', [
    'name' => 'Platform Recovery Acceptance ' . $suffix,
    'slug' => 'platform-recovery-' . $suffix,
    'branch_name' => 'Main Branch',
    'branch_code' => 'MAIN',
], $headers), [201], 'platform school onboarding');
$tenantId = $created['data']['tenant']['id'] ?? '';
if ($tenantId === '') exit("FAIL platform school onboarding did not return a tenant id.\n");

$after = platformExpect(platformCall($kernel, '/api/v1/auth/me', 'GET', [], $headers), [200], 'workspace assignment after onboarding');
$membership = collect($after['data']['memberships'] ?? [])->first(fn ($item) => ($item['id'] ?? null) === $tenantId);
if (!$membership || !in_array('school-administrator', $membership['roles'] ?? [], true)) {
    exit("FAIL platform onboarding did not assign the school-administrator workspace membership.\n");
}
echo "PLATFORM RECOVERY ACCEPTANCE PASSED\n";
