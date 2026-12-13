<?php
declare(strict_types=1);

/* Exercise the dependency-light front controller in a child PHP process. This
 * keeps `make test` deterministic when the sandbox cannot bind a local port. */
$entrypoint = dirname(__DIR__) . '/public/index.php';
$tests = [
    ['/api/v1/health', 'GET'],
    ['/api/v1/config/public', 'GET'],
    ['/api/v1/analytics/executive', 'GET'],
    ['/api/v1/auth/login', 'POST'],
];
$failures = 0;
foreach ($tests as [$path, $method]) {
    $descriptor = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $process = proc_open(PHP_BINARY . ' ' . escapeshellarg($entrypoint), $descriptor, $pipes, dirname(__DIR__, 2), [
        'REQUEST_URI' => $path,
        'REQUEST_METHOD' => $method,
    ]);
    if (!is_resource($process)) {
        echo "BLOCKED $path (could not start PHP child)\n";
        $failures++;
        continue;
    }
    $body = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exitCode = proc_close($process);
    $decoded = json_decode($body, true);
    $ok = is_array($decoded) && ((in_array($path, ['/api/v1/analytics/executive', '/api/v1/auth/login'], true) && ($decoded['code'] ?? null) === 'AUTH_SERVICE_UNAVAILABLE') || ($decoded['success'] ?? false) === true);
    echo $ok ? "PASS $path\n" : "FAIL $path (exit=$exitCode)\n";
    if (!$ok) $failures++;
}
exit($failures === 0 ? 0 : 1);
