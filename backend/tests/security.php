<?php
declare(strict_types=1);

/* Opt-in security acceptance test. It enables MFA on the supplied disposable
 * account, verifies a real TOTP challenge, then disables MFA again. */
error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$required = ['EDUCORE_SECURITY_EMAIL', 'EDUCORE_SECURITY_PASSWORD'];
foreach ($required as $name) {
    if (getenv($name) === false || getenv($name) === '') {
        echo "SKIP security acceptance: set EDUCORE_SECURITY_EMAIL and EDUCORE_SECURITY_PASSWORD.\n";
        exit(0);
    }
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);

function securityCall($kernel, string $path, string $method, array $payload = [], array $headers = []): array
{
    global $app;
    if ($app->bound('auth')) $app->make('auth')->forgetGuards();
    $server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/x-www-form-urlencoded'];
    foreach ($headers as $key => $value) $server['HTTP_' . strtoupper(str_replace('-', '_', $key))] = $value;
    $request = \Illuminate\Http\Request::create('http://localhost' . $path, $method, $payload, [], [], $server);
    $response = $kernel->handle($request);
    $body = json_decode($response->getContent(), true) ?: [];
    $kernel->terminate($request, $response);
    return [$response->getStatusCode(), $body];
}

function securityExpect(array $result, array $statuses, string $label): array
{
    [$status, $body] = $result;
    if (!in_array($status, $statuses, true)) {
        fwrite(STDERR, "FAIL {$label}: HTTP {$status} " . json_encode($body) . "\n");
        exit(1);
    }
    echo "PASS {$label} (HTTP {$status})\n";
    return $body;
}

function base32Decode(string $value): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper($value)) as $character) $bits .= str_pad(decbin(strpos($alphabet, $character)), 5, '0', STR_PAD_LEFT);
    $bytes = '';
    foreach (str_split($bits, 8) as $chunk) if (strlen($chunk) === 8) $bytes .= chr(bindec($chunk));
    return $bytes;
}

function totp(string $secret): string
{
    $counter = (int) floor(time() / 30);
    $digest = hash_hmac('sha1', pack('N*', 0) . pack('N*', $counter), base32Decode($secret), true);
    $offset = ord($digest[19]) & 0x0f;
    $value = ((ord($digest[$offset]) & 0x7f) << 24) | ((ord($digest[$offset + 1]) & 0xff) << 16) | ((ord($digest[$offset + 2]) & 0xff) << 8) | (ord($digest[$offset + 3]) & 0xff);
    return str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT);
}

$login = securityExpect(securityCall($kernel, '/api/v1/auth/token', 'POST', ['email' => getenv('EDUCORE_SECURITY_EMAIL'), 'password' => getenv('EDUCORE_SECURITY_PASSWORD')]), [200], 'security token login');
$token = $login['data']['token'] ?? '';
$headers = ['Authorization' => 'Bearer ' . $token];
$setup = securityExpect(securityCall($kernel, '/api/v1/auth/mfa/setup', 'POST', [], $headers), [200], 'MFA setup');
$secret = $setup['data']['secret'] ?? '';
if ($secret === '') exit("FAIL MFA setup did not return a TOTP secret.\n");
$code = totp($secret);
securityExpect(securityCall($kernel, '/api/v1/auth/mfa/confirm', 'POST', ['code' => $code], $headers), [200], 'MFA confirmation');
$challenge = securityExpect(securityCall($kernel, '/api/v1/auth/token', 'POST', ['email' => getenv('EDUCORE_SECURITY_EMAIL'), 'password' => getenv('EDUCORE_SECURITY_PASSWORD')]), [202], 'MFA challenge required');
$challengeId = $challenge['data']['challenge_id'] ?? '';
$verified = securityExpect(securityCall($kernel, '/api/v1/auth/mfa/verify', 'POST', ['challenge_id' => $challengeId, 'code' => totp($secret)]), [200], 'MFA challenge verification');
$verifiedToken = $verified['data']['token'] ?? '';
$verifiedHeaders = ['Authorization' => 'Bearer ' . $verifiedToken];
$security = securityExpect(securityCall($kernel, '/api/v1/auth/security', 'GET', [], $verifiedHeaders), [200], 'security status');
if (($security['data']['mfa_enabled'] ?? false) !== true) exit("FAIL security status did not report enabled MFA.\n");
securityExpect(securityCall($kernel, '/api/v1/auth/profile', 'GET', [], $verifiedHeaders), [200], 'profile endpoint');
securityExpect(securityCall($kernel, '/api/v1/auth/login-history', 'GET', [], $verifiedHeaders), [200], 'login history endpoint');
securityExpect(securityCall($kernel, '/api/v1/auth/mfa/disable', 'POST', ['code' => totp($secret)], $verifiedHeaders), [200], 'MFA disable and cleanup');
echo "SECURITY ACCEPTANCE PASSED\n";
