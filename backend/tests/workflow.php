<?php
declare(strict_types=1);

/*
 * Opt-in, database-backed acceptance test. It intentionally creates records,
 * so it must be run only against a disposable tenant/database:
 *
 * EDUCORE_ACCEPTANCE_EMAIL=... EDUCORE_ACCEPTANCE_PASSWORD=... \
 * EDUCORE_ACCEPTANCE_TENANT=... EDUCORE_ACCEPTANCE_BRANCH=... \
 * php backend/tests/workflow.php
 */
error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$required = ['EDUCORE_ACCEPTANCE_EMAIL', 'EDUCORE_ACCEPTANCE_PASSWORD', 'EDUCORE_ACCEPTANCE_TENANT', 'EDUCORE_ACCEPTANCE_BRANCH'];
foreach ($required as $name) {
    if (getenv($name) === false || getenv($name) === '') {
        echo "SKIP workflow acceptance: set EDUCORE_ACCEPTANCE_EMAIL, EDUCORE_ACCEPTANCE_PASSWORD, EDUCORE_ACCEPTANCE_TENANT, and EDUCORE_ACCEPTANCE_BRANCH.\n";
        exit(0);
    }
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$kernel = $app->make(\Illuminate\Contracts\Http\Kernel::class);
$tenant = (string) getenv('EDUCORE_ACCEPTANCE_TENANT');
$branch = (string) getenv('EDUCORE_ACCEPTANCE_BRANCH');
$suffix = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));

function callApi($kernel, string $path, string $method, array $payload = [], array $headers = []): array
{
    global $app;
    if ($app->bound('auth')) $app->make('auth')->forgetGuards();
    $server = [
        'HTTP_ACCEPT' => 'application/json',
        // Request::create receives the payload as request parameters in this
        // in-process test; form encoding keeps Laravel's input bag populated.
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
    ];
    foreach ($headers as $key => $value) $server['HTTP_' . strtoupper(str_replace('-', '_', $key))] = $value;
    $request = \Illuminate\Http\Request::create('http://localhost' . $path, $method, $payload, [], [], $server);
    $response = $kernel->handle($request);
    $body = json_decode($response->getContent(), true) ?: [];
    $kernel->terminate($request, $response);
    return [$response->getStatusCode(), $body];
}

function expect(array $result, array $statuses, string $step): array
{
    [$status, $body] = $result;
    if (!in_array($status, $statuses, true)) {
        fwrite(STDERR, "FAIL {$step}: HTTP {$status} " . json_encode($body) . "\n");
        exit(1);
    }
    echo "PASS {$step} (HTTP {$status})\n";
    return $body;
}

$login = expect(callApi($kernel, '/api/v1/auth/token', 'POST', [
    'email' => getenv('EDUCORE_ACCEPTANCE_EMAIL'),
    'password' => getenv('EDUCORE_ACCEPTANCE_PASSWORD'),
    'device_name' => 'workflow-test',
]), [200], 'token login');
$token = $login['data']['token'] ?? '';
if ($token === '') exit("FAIL token login did not return a bearer token.\n");
$headers = ['Authorization' => 'Bearer ' . $token, 'X-Tenant-Id' => $tenant];

$branchRecord = expect(callApi($kernel, '/api/v1/modules/branches', 'POST', [
    'code' => 'AUTO-BRANCH-' . $suffix,
    'name' => 'Acceptance Branch ' . $suffix,
    'status' => 'active',
], $headers), [201], 'branch creation');
$branch = $branchRecord['data']['record']['id'] ?? $branch;

$employee = expect(callApi($kernel, '/api/v1/modules/employees', 'POST', [
    'employee_identifier' => 'AUTO-EMP-' . $suffix,
    'full_name' => 'Acceptance Teacher ' . $suffix,
    'employee_classification' => 'teacher',
    'employment_type' => 'full_time',
    'status' => 'active',
], $headers), [201], 'teacher creation');
expect(callApi($kernel, '/api/v1/modules/guardians', 'POST', [
    'full_name' => 'Acceptance Guardian ' . $suffix,
    'relationship_label' => 'parent',
    'email' => strtolower('guardian-' . $suffix . '@example.com'),
    'verification_status' => 'verified',
], $headers), [201], 'guardian creation');

$student = expect(callApi($kernel, '/api/v1/students', 'POST', [
    'branch_id' => $branch,
    'student_identifier' => 'AUTO-STU-' . $suffix,
    'full_name' => 'Acceptance Student ' . $suffix,
    'status' => 'active',
    'admission_date' => date('Y-m-d'),
], $headers), [201], 'student creation');
$studentId = $student['data']['student']['id'];

$academic = expect(callApi($kernel, '/api/v1/workflows/academic/setup', 'POST', [
    'branch_id' => $branch,
    'year_code' => 'AUTO-YEAR-' . $suffix,
    'year_name' => 'Acceptance Year ' . $suffix,
    'start_date' => date('Y-01-01'),
    'end_date' => date('Y-12-31'),
    'grade_code' => 'AUTO-GRADE-' . $suffix,
    'grade_name' => 'Acceptance Grade',
    'class_code' => 'AUTO-CLASS-' . $suffix,
    'class_name' => 'Acceptance Class',
    'subject_code' => 'AUTO-SUBJECT-' . $suffix,
    'subject_name' => 'Acceptance Subject',
], $headers), [201], 'academic setup');
$ids = $academic['data'];

$enrollment = expect(callApi($kernel, '/api/v1/workflows/enrollments', 'POST', [
    'student_id' => $studentId,
    'branch_id' => $branch,
    'academic_year_id' => $ids['year_id'],
    'status' => 'active',
], $headers), [201], 'student enrollment');
$enrollmentId = $enrollment['data']['enrollment']['id'];

expect(callApi($kernel, '/api/v1/workflows/attendance', 'POST', [
    'student_id' => $studentId,
    'enrollment_id' => $enrollmentId,
    'branch_id' => $branch,
    'service_date' => date('Y-m-d'),
    'status' => 'present',
    'class_id' => $ids['class_id'],
    'section_id' => $ids['section_id'],
    'subject_id' => $ids['subject_id'],
], $headers), [201], 'attendance recording');
$exam = expect(callApi($kernel, '/api/v1/workflows/examinations', 'POST', [
    'branch_id' => $branch,
    'academic_year_id' => $ids['year_id'],
    'subject_id' => $ids['subject_id'],
    'student_id' => $studentId,
    'enrollment_id' => $enrollmentId,
    'code' => 'AUTO-EXAM-' . $suffix,
    'name' => 'Acceptance Examination',
    'total_marks' => 100,
    'duration_minutes' => 60,
], $headers), [201], 'examination registration');

expect(callApi($kernel, '/api/v1/workflows/results', 'POST', [
    'student_id' => $studentId,
    'enrollment_id' => $enrollmentId,
    'academic_year_id' => $ids['year_id'],
    'subject_id' => $ids['subject_id'],
    'section_id' => $ids['section_id'],
    'class_subject_id' => $ids['classSubject_id'],
    'score' => 88,
    'maximum_score' => 100,
], $headers), [201], 'result and GPA calculation');
$course = expect(callApi($kernel, '/api/v1/workflows/lms/courses', 'POST', [
    'branch_id' => $branch,
    'code' => 'AUTO-COURSE-' . $suffix,
    'slug' => 'acceptance-course-' . strtolower($suffix),
    'title_en' => 'Acceptance Course',
    'course_type' => 'lesson_sequence',
    'status' => 'published',
    'visibility' => 'public',
], $headers), [201], 'course creation');
expect(callApi($kernel, '/api/v1/workflows/lms/lessons', 'POST', [
    'course_id' => $course['data']['course']['id'],
    'stable_code' => 'AUTO-LESSON-' . $suffix,
    'slug' => 'acceptance-lesson-' . strtolower($suffix),
    'lesson_type' => 'text',
    'title_en' => 'Acceptance Lesson',
    'content' => 'This lesson was created by the acceptance workflow.',
], $headers), [201], 'lesson creation');
$invoice = expect(callApi($kernel, '/api/v1/workflows/invoices', 'POST', [
    'student_id' => $studentId,
    'branch_id' => $branch,
    'invoice_number' => 'AUTO-INV-' . $suffix,
    'amount' => 1000,
    'currency' => 'MMK',
    'description' => 'Acceptance tuition',
], $headers), [201], 'invoice creation');
$invoiceId = $invoice['data']['invoice']['id'];
expect(callApi($kernel, '/api/v1/workflows/payments', 'POST', [
    'invoice_id' => $invoiceId,
    'amount' => 1000,
    'payment_number' => 'AUTO-PAY-' . $suffix,
    'idempotency_key' => 'AUTO-IDEMP-' . $suffix,
], $headers), [201], 'payment and accounting posting');
expect(callApi($kernel, '/api/v1/workflows/cms/pages/publish', 'POST', [
    'slug' => 'acceptance-' . strtolower($suffix),
    'title' => 'Acceptance page',
    'content' => 'Published by the acceptance test.',
], $headers), [201], 'CMS publication');
$intake = expect(callApi($kernel, '/api/v1/workflows/admissions/setup', 'POST', [
    'branch_id' => $branch,
    'code' => 'AUTO-INTAKE-' . $suffix,
    'name' => 'Acceptance Intake',
], $headers), [201], 'admission intake setup');
expect(callApi($kernel, '/api/v1/public/admissions/applications', 'POST', [
    'tenant_slug' => 'educore-test-school',
    'intake_id' => $intake['data']['intake']['id'],
    'branch_id' => $branch,
    'name' => 'Acceptance Applicant',
    'email' => strtolower('applicant-' . $suffix . '@example.com'),
    'requested_level' => 'Acceptance Grade',
]), [201], 'public admission application');

expect(callApi($kernel, '/api/v1/modules/students', 'GET', [], ['Authorization' => 'Bearer ' . $token, 'X-Tenant-Id' => '00000000-0000-0000-0000-000000000000']), [403], 'cross-tenant denial');
expect(callApi($kernel, '/api/v1/dashboard/overview', 'GET', [], ['Authorization' => 'Bearer invalid-token']), [401], 'unauthorized access denial');
expect(callApi($kernel, '/api/v1/auth/logout', 'POST', [], ['Authorization' => 'Bearer ' . $token]), [200], 'logout');
expect(callApi($kernel, '/api/v1/dashboard/overview', 'GET', [], ['Authorization' => 'Bearer ' . $token, 'X-Tenant-Id' => $tenant]), [401], 'revoked token denial');
echo "WORKFLOW ACCEPTANCE PASSED\n";
