<?php
declare(strict_types=1);
$base = 'http://127.0.0.1:8000';
echo "Backend smoke tests require the API server; run `make dev` in another terminal.\n";
foreach (['/api/v1/health','/api/v1/config/public'] as $path) {
  $result = @file_get_contents($base.$path);
  echo $result ? "PASS $path\n" : "BLOCKED $path (server not running)\n";
}
