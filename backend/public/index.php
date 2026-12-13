<?php
declare(strict_types=1);

if (PHP_VERSION_ID >= 80500) error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);

/* Use the recovered Laravel application when Composer is available. Keep the
 * dependency-light probe below for environments that cannot install vendor/. */
$laravelAutoload = dirname(__DIR__) . '/vendor/autoload.php';
$laravelFramework = dirname(__DIR__) . '/vendor/laravel/framework/src/Illuminate/Foundation/Application.php';
$laravelBootstrap = dirname(__DIR__) . '/bootstrap/app.php';
if (is_file($laravelAutoload) && is_file($laravelFramework) && is_file($laravelBootstrap)) {
    require $laravelAutoload;
    $app = require_once $laravelBootstrap;
    $app->handleRequest(Illuminate\Http\Request::capture());
    exit;
}

/* Dependency-light API probe used when Laravel dependencies cannot be installed.
 * The intended Laravel entrypoint remains this same public boundary. */
$requestId = $_SERVER['HTTP_X_REQUEST_ID'] ?? bin2hex(random_bytes(8));
header('Content-Type: application/json; charset=utf-8');
header('X-Request-Id: ' . $requestId);
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$respond = static function (int $status, array $body): never { http_response_code($status); echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
$ok = static fn(string $message, mixed $data = []): array => ['success' => true, 'message' => $message, 'data' => $data];

if ($method !== 'GET' && $path !== '/api/v1/health' && $path !== '/api/v1/auth/login' && $path !== '/api/v1/auth/token') $respond(401, ['success'=>false,'message'=>'Authentication is required.','code'=>'UNAUTHENTICATED']);
if ($path === '/api/v1/health') $respond(200, $ok('EDUCORE API is healthy.', ['service'=>'api','version'=>'v1','request_id'=>$requestId]));
if ($path === '/api/v1/auth/login') $respond(503, ['success'=>false,'message'=>'Authentication services are not configured in this environment.','code'=>'AUTH_SERVICE_UNAVAILABLE','errors'=>['dependency'=>['Laravel, PostgreSQL, and Sanctum dependencies are required.']]]);
if ($path === '/api/v1/readiness') {
  $pdo = null; $dbReady = false;
  try { $pdo = new PDO('pgsql:host='.getenv('DB_HOST').';port='.getenv('DB_PORT').';dbname='.getenv('DB_DATABASE'), getenv('DB_USERNAME'), getenv('DB_PASSWORD'), [PDO::ATTR_TIMEOUT=>1]); $dbReady = true; } catch (Throwable) {}
  $respond($dbReady ? 200 : 503, ['success'=>$dbReady,'message'=>$dbReady?'Service is ready.':'Service dependencies are not ready.','code'=>$dbReady?null:'NOT_READY','data'=>['database'=>$dbReady?'ready':'unavailable','redis'=>'unverified']]);
}
if ($path === '/api/v1/config/public') $respond(200, $ok('Public configuration loaded.', ['app_name'=>'EDUCORE','tagline'=>'Smart Education Management','locales'=>['en','my'],'timezone'=>getenv('APP_TIMEZONE') ?: 'Asia/Yangon','currency'=>getenv('APP_CURRENCY') ?: 'MMK']));
$authPrefixes = ['/api/v1/auth/', '/api/v1/security/', '/api/v1/profile', '/api/v1/tenants/', '/api/v1/workspaces', '/api/v1/platform/', '/api/v1/registration/', '/api/v1/users/', '/api/v1/roles/', '/api/v1/students/', '/api/v1/admissions/', '/api/v1/academics/', '/api/v1/employees/', '/api/v1/teachers/', '/api/v1/guardians/', '/api/v1/parent/', '/api/v1/attendance/', '/api/v1/leave/', '/api/v1/timetables/', '/api/v1/calendar/', '/api/v1/examinations/', '/api/v1/question-banks/', '/api/v1/grading/', '/api/v1/results/', '/api/v1/transcripts/', '/api/v1/certificates/', '/api/v1/lms/', '/api/v1/courses/', '/api/v1/learning/', '/api/v1/course-enrollments/', '/api/v1/assignments/', '/api/v1/homework/', '/api/v1/projects/', '/api/v1/submissions/', '/api/v1/quizzes/', '/api/v1/finance/', '/api/v1/fees/', '/api/v1/invoices/', '/api/v1/payments/', '/api/v1/receipts/', '/api/v1/accounting/', '/api/v1/journals/', '/api/v1/ledger/', '/api/v1/budgets/', '/api/v1/reconciliation/', '/api/v1/hr/', '/api/v1/payroll/', '/api/v1/salaries/', '/api/v1/payslips/', '/api/v1/employee-loans/', '/api/v1/library/', '/api/v1/catalog/', '/api/v1/circulation/', '/api/v1/digital-library/', '/api/v1/transport/', '/api/v1/fleet/', '/api/v1/routes/', '/api/v1/trips/', '/api/v1/tracking/', '/api/v1/hostel/', '/api/v1/dormitories/', '/api/v1/residencies/', '/api/v1/roll-call/', '/api/v1/outpasses/', '/api/v1/operations/', '/api/v1/inventory/', '/api/v1/assets/', '/api/v1/clinic/', '/api/v1/facilities/', '/api/v1/communication/', '/api/v1/messages/', '/api/v1/announcements/', '/api/v1/notifications/', '/api/v1/meetings/', '/api/v1/portal/', '/api/v1/student-portal/', '/api/v1/teacher-portal/', '/api/v1/guardian-portal/', '/api/v1/employee-portal/', '/api/v1/mobile/', '/api/v1/mobile-devices/', '/api/v1/mobile-sync/', '/api/v1/mobile-notifications/', '/api/v1/analytics/', '/api/v1/reports/', '/api/v1/ai/', '/api/v1/website/', '/api/v1/cms/', '/api/v1/applicant/'];
foreach ($authPrefixes as $prefix) if (str_starts_with($path, $prefix)) $respond(503, ['success'=>false,'message'=>'Authentication services are not configured in this environment.','code'=>'AUTH_SERVICE_UNAVAILABLE','errors'=>['dependency'=>['PostgreSQL and Laravel authentication dependencies are required.']]]);
$respond(404, ['success'=>false,'message'=>'The requested resource was not found.','code'=>'NOT_FOUND']);

