<?php
declare(strict_types=1);

/* Opt-in web-session acceptance. It exercises the same stateful Sanctum path
 * used by the React admin login, including MFA challenge completion. */
error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$email = getenv('EDUCORE_WEB_EMAIL') ?: getenv('EDUCORE_ACCEPTANCE_EMAIL');
$password = getenv('EDUCORE_WEB_PASSWORD') ?: getenv('EDUCORE_ACCEPTANCE_PASSWORD');
if (!$email || !$password) {
    echo "SKIP web auth acceptance: set EDUCORE_WEB_EMAIL/EDUCORE_WEB_PASSWORD or acceptance credentials.\n";
    exit(0);
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$nonStateful = ['Origin' => '', 'Referer' => ''];
$webTestIp = '10.200.' . (getmypid() % 200) . '.' . ((int) (microtime(true) * 1000) % 200 + 1);

/** @return array{status:int,body:array,cookies:array<string,string>} */
function webCall($kernel, string $path, string $method, array $payload = [], array $cookies = [], array $headers = []): array
{
    global $app, $webTestIp;
    if ($app->bound('auth')) $app->make('auth')->forgetGuards();
    $server = [
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_ORIGIN' => 'http://localhost:5173',
        'HTTP_REFERER' => 'http://localhost:5173/login',
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        // Keep this self-contained acceptance run outside any prior local
        // login-attempt bucket while preserving the real limiter behavior.
        'REMOTE_ADDR' => $webTestIp,
    ];
    foreach ($headers as $key => $value) $server['HTTP_' . strtoupper(str_replace('-', '_', $key))] = $value;
    $request = \Illuminate\Http\Request::create('http://localhost' . $path, $method, $payload, $cookies, [], $server);
    $response = $kernel->handle($request);
    $body = json_decode($response->getContent(), true) ?: [];
    foreach ($response->headers->getCookies() as $cookie) $cookies[$cookie->getName()] = $cookie->getValue();
    $kernel->terminate($request, $response);
    return ['status' => $response->getStatusCode(), 'body' => $body, 'cookies' => $cookies];
}

function webExpect(array $result, array $statuses, string $label): array
{
    if (!in_array($result['status'], $statuses, true)) {
        fwrite(STDERR, "FAIL {$label}: HTTP {$result['status']} " . json_encode($result['body']) . "\n");
        exit(1);
    }
    echo "PASS {$label} (HTTP {$result['status']})\n";
    return $result['body'];
}

function cookieHeader(array $cookies): string
{
    return collect($cookies)->map(fn (string $value, string $name): string => $name . '=' . $value)->implode('; ');
}

function base32Decode(string $value): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'; $bits = ''; 
    foreach (str_split(strtoupper($value)) as $character) $bits .= str_pad(decbin(strpos($alphabet, $character)), 5, '0', STR_PAD_LEFT);
    $bytes = ''; foreach (str_split($bits, 8) as $chunk) if (strlen($chunk) === 8) $bytes .= chr(bindec($chunk));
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

// Recover from an interrupted disposable run through the public auth API.
$preflight = webCall($kernel, '/api/v1/auth/token', 'POST', ['email' => $email, 'password' => $password], [], $nonStateful);
if ($preflight['status'] === 202) {
    $method = \Illuminate\Support\Facades\DB::table('user_mfa_methods')
        ->join('users', 'users.id', '=', 'user_mfa_methods.user_id')
        ->where('users.email', $email)
        ->where('user_mfa_methods.method', 'totp')
        ->whereNotNull('user_mfa_methods.confirmed_at')
        ->first(['user_mfa_methods.user_id', 'user_mfa_methods.encrypted_secret']);
    if (!$method) exit("FAIL existing MFA state could not be recovered.\n");
    $secret = \Illuminate\Support\Facades\Crypt::decryptString($method->encrypted_secret);
    $challengeId = (string) ($preflight['body']['data']['challenge_id'] ?? '');
    $verified = webCall($kernel, '/api/v1/auth/mfa/verify', 'POST', ['challenge_id' => $challengeId, 'code' => totp($secret)], [], $nonStateful);
    if ($verified['status'] !== 200) exit("FAIL existing MFA challenge recovery returned HTTP {$verified['status']}.\n");
    $recoveryToken = (string) ($verified['body']['data']['token'] ?? '');
    $cleanup = webCall($kernel, '/api/v1/auth/mfa/disable', 'POST', ['code' => totp($secret)], [], [...$nonStateful, 'Authorization' => 'Bearer ' . $recoveryToken]);
    if ($cleanup['status'] !== 200) exit("FAIL existing MFA cleanup returned HTTP {$cleanup['status']}.\n");
    echo "PASS interrupted MFA state recovered\n";
}

$cookies = [];
$csrf = webCall($kernel, '/sanctum/csrf-cookie', 'GET', [], $cookies);
$cookies = $csrf['cookies'];
webExpect($csrf, [204], 'web CSRF cookie');
$xsrf = urldecode($cookies['XSRF-TOKEN'] ?? '');
if ($xsrf === '') exit("FAIL web CSRF cookie did not include XSRF-TOKEN.\n");

$login = webCall($kernel, '/api/v1/auth/login', 'POST', ['email' => $email, 'password' => $password], $cookies, ['X-XSRF-TOKEN' => $xsrf, 'Cookie' => cookieHeader($cookies)]);
webExpect($login, [200], 'web session login');
$cookies = $login['cookies'];
$xsrf = urldecode($cookies['XSRF-TOKEN'] ?? $xsrf);
$me = webCall($kernel, '/api/v1/auth/me', 'GET', [], $cookies, ['Cookie' => cookieHeader($cookies)]);
webExpect($me, [200], 'web session current user');

$tokenLogin = webCall($kernel, '/api/v1/auth/token', 'POST', ['email' => $email, 'password' => $password], [], $nonStateful);
$tokenBody = webExpect($tokenLogin, [200], 'web acceptance token for MFA setup');
$token = (string) ($tokenBody['data']['token'] ?? '');
if ($token === '' || empty($tokenBody['data']['expires_at'])) exit("FAIL web token login did not return a finite bearer-token expiry.\n");
$bearer = ['Authorization' => 'Bearer ' . $token];
$setup = webExpect(webCall($kernel, '/api/v1/auth/mfa/setup', 'POST', [], [], [...$nonStateful, ...$bearer]), [200], 'web MFA setup');
$secret = (string) ($setup['data']['secret'] ?? '');
if ($secret === '') exit("FAIL web MFA setup did not return a secret.\n");
webExpect(webCall($kernel, '/api/v1/auth/mfa/confirm', 'POST', ['code' => totp($secret)], [], [...$nonStateful, ...$bearer]), [200], 'web MFA confirmation');

$mfaLogin = webCall($kernel, '/api/v1/auth/login', 'POST', ['email' => $email, 'password' => $password], $cookies, ['X-XSRF-TOKEN' => $xsrf, 'Cookie' => cookieHeader($cookies)]);
$mfaBody = webExpect($mfaLogin, [202], 'web MFA challenge');
$challengeId = (string) ($mfaBody['data']['challenge_id'] ?? '');
if ($challengeId === '') exit("FAIL web MFA challenge did not return an id.\n");
$cookies = $mfaLogin['cookies'];
$xsrf = urldecode($cookies['XSRF-TOKEN'] ?? $xsrf);
$verified = webCall($kernel, '/api/v1/auth/mfa/verify', 'POST', ['challenge_id' => $challengeId, 'code' => totp($secret)], $cookies, ['X-XSRF-TOKEN' => $xsrf, 'Cookie' => cookieHeader($cookies)]);
webExpect($verified, [200], 'web MFA verification');
$cookies = $verified['cookies'];
$xsrf = urldecode($cookies['XSRF-TOKEN'] ?? $xsrf);
webExpect(webCall($kernel, '/api/v1/auth/me', 'GET', [], $cookies, ['Cookie' => cookieHeader($cookies)]), [200], 'web MFA authenticated session');

webExpect(webCall($kernel, '/api/v1/auth/logout', 'POST', [], $cookies, ['X-XSRF-TOKEN' => $xsrf, 'Cookie' => cookieHeader($cookies)]), [200], 'web session logout');
webExpect(webCall($kernel, '/api/v1/auth/me', 'GET', [], $cookies, ['Cookie' => cookieHeader($cookies)]), [401], 'web session denial after logout');

webExpect(webCall($kernel, '/api/v1/auth/mfa/disable', 'POST', ['code' => totp($secret)], [], [...$nonStateful, 'Authorization' => 'Bearer ' . $token]), [200], 'web MFA cleanup');
echo "WEB AUTH ACCEPTANCE PASSED\n";
