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
$me = expect(callApi($kernel, '/api/v1/auth/me', 'GET', [], ['Authorization' => 'Bearer ' . $token]), [200], 'mobile workspace role metadata');
if (!array_key_exists('roles', $me['data']['memberships'][0] ?? [])) exit("FAIL mobile workspace role metadata missing roles.\n");
$catalog = expect(callApi($kernel, '/api/v1/modules', 'GET', [], $headers), [200], 'permission-aware module catalog');
$catalogItems = array_merge(...array_map(static fn (array $group): array => $group['items'] ?? [], $catalog['data']['groups'] ?? []));
$branchModule = current(array_filter($catalogItems, static fn (array $item): bool => ($item['key'] ?? null) === 'branches'));
if (($branchModule['available'] ?? false) !== true) exit("FAIL permission-aware module catalog did not expose branches.\n");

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
$employeeId = $employee['data']['record']['id'];
$guardian = expect(callApi($kernel, '/api/v1/modules/guardians', 'POST', [
    'full_name' => 'Acceptance Guardian ' . $suffix,
    'relationship_label' => 'parent',
    'email' => strtolower('guardian-' . $suffix . '@example.com'),
    'verification_status' => 'verified',
], $headers), [201], 'guardian creation');
$guardianId = $guardian['data']['record']['id'];

$student = expect(callApi($kernel, '/api/v1/students', 'POST', [
    'branch_id' => $branch,
    'student_identifier' => 'AUTO-STU-' . $suffix,
    'full_name' => 'Acceptance Student ' . $suffix,
    'status' => 'active',
    'admission_date' => date('Y-m-d'),
], $headers), [201], 'student creation');
$studentId = $student['data']['student']['id'];
expect(callApi($kernel, '/api/v1/workflows/guardians/link', 'POST', [
    'student_id' => $studentId,
    'guardian_id' => $guardianId,
    'relationship_type' => 'parent',
    'is_primary' => true,
    'is_emergency_contact' => true,
    'pickup_authorized' => true,
    'educational_access' => true,
    'financial_access' => true,
    'consent_authority' => true,
    'user_id' => $me['data']['user']['id'],
], $headers), [201], 'guardian relationship workflow');
expect(callApi($kernel, '/api/v1/workflows/guardians/safeguarding', 'POST', [
    'student_id' => $studentId,
    'guardian_id' => $guardianId,
    'authority_type' => 'parental_authority',
    'restriction_scope' => 'finance_only',
    'evidence_reference' => 'Acceptance safeguarding record',
    'branch_id' => $branch,
    'pickup_person_name' => 'Acceptance Guardian',
    'pickup_person_phone' => '+959000000000',
    'authorization_type' => 'guardian',
    'valid_on' => date('Y-m-d'),
], $headers), [201], 'guardian safeguarding workflow');

expect(callApi($kernel, '/api/v1/workflows/hr/attendance', 'POST', [
    'employee_id' => $employeeId,
    'branch_id' => $branch,
    'service_date' => date('Y-m-d'),
    'status' => 'present',
    'recorded_minutes' => 480,
], $headers), [201], 'employee attendance workflow');
expect(callApi($kernel, '/api/v1/workflows/hr/leave', 'POST', [
    'employee_id' => $employeeId,
    'starts_on' => date('Y-m-d', strtotime('+7 days')),
    'ends_on' => date('Y-m-d', strtotime('+8 days')),
    'reason' => 'Acceptance leave request',
], $headers), [201], 'leave request workflow');
$salary = expect(callApi($kernel, '/api/v1/workflows/hr/salary/assign', 'POST', [
    'employee_id' => $employeeId,
    'structure_code' => 'AUTO-SALARY-' . $suffix,
    'structure_name' => 'Acceptance salary structure',
    'component_code' => 'AUTO-BASIC-' . $suffix,
    'component_name' => 'Acceptance basic salary',
    'component_type' => 'earning',
    'amount' => 500000,
    'currency' => 'MMK',
    'effective_from' => date('Y-m-d'),
    'benefit_name' => 'Acceptance transport allowance',
    'benefit_amount' => 25000,
], $headers), [201], 'salary assignment workflow');
$tax = expect(callApi($kernel, '/api/v1/workflows/payroll/tax/configure', 'POST', [
    'code' => 'AUTO-TAX-' . $suffix,
    'name' => 'Acceptance payroll tax',
    'effective_from' => date('Y-m-d'),
    'lower_bound' => 0,
    'upper_bound' => 1000000,
    'rate' => 0.05,
    'gross_amount' => 500000,
], $headers), [201], 'payroll tax configuration workflow');
if ((float) ($tax['data']['calculated_tax'] ?? 0) !== 25000.0) exit("FAIL payroll tax calculation was not persisted/calculated.\n");
$payroll = expect(callApi($kernel, '/api/v1/workflows/payroll/run', 'POST', [
    'employee_id' => $employeeId,
    'period_code' => 'AUTO-PERIOD-' . $suffix,
    'starts_on' => date('Y-m-01'),
    'ends_on' => date('Y-m-t'),
    'pay_on' => date('Y-m-d', strtotime('+5 days')),
    'run_number' => 'AUTO-RUN-' . $suffix,
    'gross_amount' => 500000,
    'deduction_amount' => 25000,
    'employer_amount' => 10000,
    'currency' => 'MMK',
], $headers), [201], 'payroll calculation workflow');
expect(callApi($kernel, '/api/v1/workflows/payroll/pay', 'POST', [
    'payroll_run_id' => $payroll['data']['run']['id'],
    'employee_id' => $employeeId,
    'batch_number' => 'AUTO-BATCH-' . $suffix,
    'transaction_reference' => 'AUTO-TX-' . $suffix,
], $headers), [201], 'payroll payment workflow');
expect(callApi($kernel, '/api/v1/workflows/health/visits', 'POST', [
    'student_id' => $studentId,
    'branch_id' => $branch,
    'incident_type' => 'routine_check',
    'description' => 'Acceptance health visit',
], $headers), [201], 'clinic visit workflow');
expect(callApi($kernel, '/api/v1/workflows/health/profiles', 'POST', [
    'student_id' => $studentId,
    'blood_group' => 'O+',
    'emergency_notes' => 'Call the primary guardian for urgent events.',
    'consent_status' => 'granted',
    'allergen' => 'Peanuts',
    'allergy_severity' => 'high',
    'allergy_reaction' => 'Anaphylaxis risk',
], $headers), [201], 'student health profile workflow');
$medication = expect(callApi($kernel, '/api/v1/workflows/health/medications/authorize', 'POST', [
    'student_id' => $studentId,
    'medication_name' => 'Acceptance medication',
    'instructions' => 'Administer after lunch when authorized.',
    'starts_on' => date('Y-m-d'),
    'ends_on' => date('Y-m-d', strtotime('+30 days')),
], $headers), [201], 'medication authorization workflow');
expect(callApi($kernel, '/api/v1/workflows/health/medications/administer', 'POST', [
    'authorization_id' => $medication['data']['authorization']['id'],
    'administered_at' => date(DATE_ATOM),
    'outcome' => 'given',
    'notes' => 'Acceptance administration recorded.',
], $headers), [201], 'medication administration workflow');
$transport = expect(callApi($kernel, '/api/v1/workflows/transport/assign', 'POST', [
    'student_id' => $studentId,
    'branch_id' => $branch,
    'start_on' => date('Y-m-d'),
    'route_code' => 'AUTO-ROUTE-' . $suffix,
    'route_name' => 'Acceptance Route',
], $headers), [201], 'transport assignment workflow');
$trip = expect(callApi($kernel, '/api/v1/workflows/transport/trips/dispatch', 'POST', [
    'route_id' => $transport['data']['route']['id'],
    'vehicle_registration' => 'AUTO-BUS-' . $suffix,
    'trip_date' => date('Y-m-d'),
    'direction' => 'pickup',
    'student_ids' => [$studentId],
], $headers), [201], 'transport trip dispatch workflow');
$manifestId = $trip['data']['manifests'][0]['id'] ?? '';
if ($manifestId === '') exit("FAIL transport dispatch did not create a manifest.\n");
expect(callApi($kernel, '/api/v1/workflows/transport/boarding', 'POST', [
    'trip_id' => $trip['data']['trip']['id'],
    'manifest_id' => $manifestId,
    'event_key' => 'AUTO-BOARD-' . $suffix,
    'method' => 'manual',
], $headers), [201], 'transport boarding workflow');
expect(callApi($kernel, '/api/v1/workflows/transport/gps/positions', 'POST', [
    'vehicle_id' => $trip['data']['vehicle']['id'],
    'latitude' => 16.8409,
    'longitude' => 96.1735,
    'recorded_at' => date(DATE_ATOM),
    'source' => 'acceptance',
], $headers), [201], 'transport GPS workflow');
$dropoff = expect(callApi($kernel, '/api/v1/workflows/transport/dropoff', 'POST', [
    'trip_id' => $trip['data']['trip']['id'],
    'manifest_id' => $manifestId,
    'event_key' => 'AUTO-DROPOFF-' . $suffix,
    'method' => 'manual',
], $headers), [201], 'transport drop-off workflow');
expect(callApi($kernel, '/api/v1/workflows/transport/guardian-handover', 'POST', [
    'dropoff_event_id' => $dropoff['data']['dropoff']['id'],
    'guardian_id' => $guardianId,
    'handover_method' => 'verified_pickup',
], $headers), [201], 'transport guardian handover workflow');
expect(callApi($kernel, '/api/v1/workflows/transport/eta', 'POST', [
    'trip_id' => $trip['data']['trip']['id'],
    'stop_name' => 'Acceptance stop',
    'latitude' => 16.8409,
    'longitude' => 96.1735,
    'eta_at' => date(DATE_ATOM, strtotime('+20 minutes')),
    'confidence' => 0.9,
    'source' => 'acceptance',
], $headers), [201], 'transport ETA workflow');
expect(callApi($kernel, '/api/v1/workflows/transport/maintenance', 'POST', [
    'vehicle_id' => $trip['data']['vehicle']['id'],
    'schedule_name' => 'Acceptance preventive maintenance',
    'interval_days' => 30,
    'performed_on' => date('Y-m-d'),
    'cost' => 5000,
    'currency' => 'MMK',
], $headers), [201], 'transport maintenance workflow');
expect(callApi($kernel, '/api/v1/workflows/transport/fees', 'POST', [
    'subscription_id' => $transport['data']['subscription']['id'],
    'fee_code' => 'AUTO-TRANSPORT-FEE-' . $suffix,
    'fee_name' => 'Acceptance transport fee',
    'amount' => 45000,
    'currency' => 'MMK',
    'invoice_number' => 'AUTO-TRANSPORT-INV-' . $suffix,
    'due_at' => date(DATE_ATOM, strtotime('+14 days')),
], $headers), [201], 'transport fee billing workflow');
$warehouse = expect(callApi($kernel, '/api/v1/modules/warehouses', 'POST', [
    'branch_id' => $branch,
    'code' => 'AUTO-WH-' . $suffix,
    'name' => 'Acceptance Warehouse',
    'status' => 'active',
], $headers), [201], 'warehouse creation');
$item = expect(callApi($kernel, '/api/v1/modules/products', 'POST', [
    'sku' => 'AUTO-ITEM-' . $suffix,
    'name' => 'Acceptance Inventory Item',
    'status' => 'active',
], $headers), [201], 'inventory item creation');
$purchase = expect(callApi($kernel, '/api/v1/workflows/inventory/purchase-orders', 'POST', [
    'supplier_code' => 'AUTO-SUPPLIER-' . $suffix,
    'supplier_name' => 'Acceptance Supplier',
    'item_id' => $item['data']['record']['id'],
    'order_number' => 'AUTO-PO-' . $suffix,
    'quantity' => 12,
    'unit_amount' => 100,
    'currency' => 'MMK',
], $headers), [201], 'purchase order workflow');
expect(callApi($kernel, '/api/v1/workflows/inventory/goods-receipts', 'POST', [
    'purchase_order_id' => $purchase['data']['order']['id'],
    'warehouse_id' => $warehouse['data']['record']['id'],
    'item_id' => $item['data']['record']['id'],
    'receipt_number' => 'AUTO-GR-' . $suffix,
    'quantity' => 12,
], $headers), [201], 'goods receipt workflow');
expect(callApi($kernel, '/api/v1/workflows/inventory/movements', 'POST', [
    'item_id' => $item['data']['record']['id'],
    'warehouse_id' => $warehouse['data']['record']['id'],
    'quantity' => 12,
    'movement_type' => 'receipt',
    'movement_number' => 'AUTO-MOVE-' . $suffix,
    'unit_cost' => 100,
], $headers), [201], 'stock movement workflow');
$asset = expect(callApi($kernel, '/api/v1/workflows/assets/register', 'POST', [
    'category_code' => 'IT-' . $suffix,
    'category_name' => 'Acceptance IT assets',
    'useful_life_months' => 24,
    'asset_number' => 'AUTO-ASSET-' . $suffix,
    'name' => 'Acceptance Laptop',
    'acquisition_cost' => 240000,
    'currency' => 'MMK',
    'identifier_type' => 'serial',
    'identifier_value' => 'AUTO-SERIAL-' . $suffix,
], $headers), [201], 'fixed asset registration workflow');
$assetId = $asset['data']['asset']['id'];
$depreciation = expect(callApi($kernel, '/api/v1/workflows/assets/depreciate', 'POST', [
    'asset_id' => $assetId,
    'run_key' => 'AUTO-DEPR-' . $suffix,
    'policy_name' => 'Acceptance straight line',
    'method' => 'straight_line',
    'useful_life_months' => 24,
], $headers), [201], 'fixed asset depreciation workflow');
if ((float) ($depreciation['data']['book']['net_book_value'] ?? 0) >= 240000) exit("FAIL fixed asset depreciation did not reduce net book value.\n");
expect(callApi($kernel, '/api/v1/workflows/assets/dispose', 'POST', [
    'asset_id' => $assetId,
    'disposal_date' => date('Y-m-d'),
    'proceeds' => 10000,
    'currency' => 'MMK',
    'reason' => 'Acceptance disposal test',
], $headers), [201], 'fixed asset disposal workflow');
$loan = expect(callApi($kernel, '/api/v1/workflows/library/borrow', 'POST', [
    'student_id' => $studentId,
    'branch_id' => $branch,
    'title' => 'Acceptance Library Book',
    'due_on' => date('Y-m-d', strtotime('+14 days')),
], $headers), [201], 'library borrow workflow');
$renewedLoan = expect(callApi($kernel, '/api/v1/workflows/library/renew', 'POST', [
    'loan_id' => $loan['data']['loan']['id'],
    'new_due_on' => date('Y-m-d', strtotime('+21 days')),
], $headers), [201], 'library renewal workflow');
if (($renewedLoan['data']['renewal']['loan_id'] ?? null) !== $loan['data']['loan']['id']) exit("FAIL library renewal did not link the loan.\n");
expect(callApi($kernel, '/api/v1/workflows/library/return', 'POST', [
    'loan_id' => $loan['data']['loan']['id'],
    'condition_code' => 'good',
    'notes' => 'Acceptance return',
], $headers), [201], 'library return workflow');
expect(callApi($kernel, '/api/v1/workflows/library/reserve', 'POST', [
    'student_id' => $studentId,
    'title' => 'Acceptance Library Book',
], $headers), [201], 'library reservation workflow');
expect(callApi($kernel, '/api/v1/workflows/library/fines/assess', 'POST', [
    'loan_id' => $loan['data']['loan']['id'],
    'amount' => 25,
    'currency' => 'MMK',
], $headers), [201], 'library fine assessment workflow');
$hostel = expect(callApi($kernel, '/api/v1/workflows/hostel/allocate', 'POST', [
    'student_id' => $studentId,
    'branch_id' => $branch,
    'starts_on' => date('Y-m-d'),
    'hostel_code' => 'AUTO-HOSTEL-' . $suffix,
    'room_number' => 'AUTO-' . substr($suffix, 0, 4),
], $headers), [201], 'hostel allocation workflow');
expect(callApi($kernel, '/api/v1/workflows/hostel/roll-call', 'POST', [
    'hostel_id' => $hostel['data']['hostel']['id'],
    'residency_id' => $hostel['data']['residency']['id'],
    'session_date' => date('Y-m-d'),
    'session_type' => 'evening',
    'status' => 'present',
], $headers), [201], 'hostel roll-call workflow');
$hostelIncident = expect(callApi($kernel, '/api/v1/workflows/hostel/incidents', 'POST', [
    'hostel_id' => $hostel['data']['hostel']['id'],
    'residency_id' => $hostel['data']['residency']['id'],
    'incident_type' => 'maintenance',
    'severity' => 'low',
    'description' => 'Acceptance hostel incident',
], $headers), [201], 'hostel incident workflow');
expect(callApi($kernel, '/api/v1/workflows/hostel/guardian-handover', 'POST', [
    'residency_id' => $hostel['data']['residency']['id'],
    'guardian_id' => $guardianId,
], $headers), [201], 'hostel guardian handover workflow');
expect(callApi($kernel, '/api/v1/workflows/hostel/emergency-muster', 'POST', [
    'hostel_id' => $hostel['data']['hostel']['id'],
    'incident_id' => $hostelIncident['data']['incident']['id'],
    'event_type' => 'fire_drill',
    'residency_id' => $hostel['data']['residency']['id'],
    'muster_status' => 'present',
], $headers), [201], 'hostel emergency muster workflow');
expect(callApi($kernel, '/api/v1/workflows/hostel/fees', 'POST', [
    'residency_id' => $hostel['data']['residency']['id'],
    'fee_code' => 'AUTO-HOSTEL-FEE-' . $suffix,
    'fee_name' => 'Acceptance hostel fee',
    'amount' => 75000,
    'currency' => 'MMK',
    'deposit_amount' => 10000,
    'invoice_number' => 'AUTO-HOSTEL-INV-' . $suffix,
    'due_at' => date(DATE_ATOM, strtotime('+14 days')),
], $headers), [201], 'hostel fee billing workflow');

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

$timetable = expect(callApi($kernel, '/api/v1/workflows/timetable', 'POST', [
    'branch_id' => $branch,
    'academic_year_id' => $ids['year_id'],
    'academic_period_id' => $ids['period_id'],
    'section_id' => $ids['section_id'],
    'class_subject_id' => $ids['classSubject_id'],
    'teacher_employee_id' => $employeeId,
    'name' => 'Acceptance Timetable ' . $suffix,
    'period_code' => 'P1-' . $suffix,
    'period_name' => 'Period 1',
    'starts_at' => '09:00',
    'ends_at' => '10:00',
    'weekday' => 1,
    'effective_from' => date('Y-m-d', strtotime('next monday')),
], $headers), [201], 'timetable draft workflow');
expect(callApi($kernel, '/api/v1/workflows/timetable/publish', 'POST', [
    'timetable_version_id' => $timetable['data']['version']['id'],
    'effective_from' => date('Y-m-d', strtotime('next monday')),
], $headers), [201], 'timetable publication workflow');
expect(callApi($kernel, '/api/v1/workflows/timetable/occurrences', 'POST', [
    'timetable_entry_id' => $timetable['data']['entry']['id'],
    'service_date' => date('Y-m-d', strtotime('next monday')),
], $headers), [201], 'timetable occurrence workflow');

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
expect(callApi($kernel, '/api/v1/workflows/academic/transcripts/generate', 'POST', [
    'student_id' => $studentId,
    'transcript_number' => 'AUTO-TRANSCRIPT-' . $suffix,
], $headers), [201], 'transcript generation');
$certificate = expect(callApi($kernel, '/api/v1/workflows/academic/certificates/issue', 'POST', [
    'student_id' => $studentId,
    'certificate_code' => 'AUTO-CERT-' . $suffix,
    'certificate_name' => 'Acceptance Certificate',
    'template_name' => 'Acceptance Certificate Template',
    'award' => 'Acceptance Award',
], $headers), [201], 'certificate issuance');
if (($certificate['data']['verification_token'] ?? '') === '') exit("FAIL certificate issuance did not return a one-time verification token.\n");
$course = expect(callApi($kernel, '/api/v1/workflows/lms/courses', 'POST', [
    'branch_id' => $branch,
    'code' => 'AUTO-COURSE-' . $suffix,
    'slug' => 'acceptance-course-' . strtolower($suffix),
    'title_en' => 'Acceptance Course',
    'course_type' => 'lesson_sequence',
    'status' => 'published',
    'visibility' => 'public',
], $headers), [201], 'course creation');
$courseId = $course['data']['course']['id'];
$lesson = expect(callApi($kernel, '/api/v1/workflows/lms/lessons', 'POST', [
    'course_id' => $courseId,
    'stable_code' => 'AUTO-LESSON-' . $suffix,
    'slug' => 'acceptance-lesson-' . strtolower($suffix),
    'lesson_type' => 'text',
    'title_en' => 'Acceptance Lesson',
    'content' => 'This lesson was created by the acceptance workflow.',
], $headers), [201], 'lesson creation');
$lmsEnrollment = expect(callApi($kernel, '/api/v1/workflows/lms/enrollments', 'POST', [
    'course_id' => $courseId,
    'student_id' => $studentId,
    'source' => 'acceptance',
], $headers), [201], 'LMS course enrollment');
expect(callApi($kernel, '/api/v1/workflows/lms/progress', 'POST', [
    'enrollment_id' => $lmsEnrollment['data']['enrollment']['id'],
    'lesson_id' => $lesson['data']['lesson']['id'],
    'progress_percent' => 100,
    'status' => 'completed',
], $headers), [201], 'LMS lesson progress');
$assignment = expect(callApi($kernel, '/api/v1/workflows/assignments', 'POST', [
    'branch_id' => $branch,
    'course_id' => $courseId,
    'subject_id' => $ids['subject_id'],
    'code' => 'AUTO-ASSIGNMENT-' . $suffix,
    'assignment_type' => 'homework',
    'title' => 'Acceptance assignment',
    'instructions' => 'Submit the acceptance assignment.',
    'max_score' => 100,
    'status' => 'published',
    'student_ids' => [$studentId],
], $headers), [201], 'assignment publication');
$submission = expect(callApi($kernel, '/api/v1/workflows/assignments/submit', 'POST', [
    'assignment_id' => $assignment['data']['assignment']['id'],
    'student_id' => $studentId,
    'body' => 'Acceptance submission body',
    'final' => true,
], $headers), [201], 'assignment submission');
$evaluation = expect(callApi($kernel, '/api/v1/workflows/assignments/evaluate', 'POST', [
    'submission_id' => $submission['data']['submission']['id'],
    'score' => 95,
    'private_notes' => 'Acceptance evaluation',
    'publish' => true,
], $headers), [201], 'assignment evaluation and publication');
if (($evaluation['data']['publication']['status'] ?? null) !== 'published') exit("FAIL assignment evaluation did not publish a grade.\n");
$quiz = expect(callApi($kernel, '/api/v1/workflows/quizzes', 'POST', [
    'course_id' => $courseId,
    'subject_id' => $ids['subject_id'],
    'code' => 'AUTO-QUIZ-' . $suffix,
    'title' => 'Acceptance quiz',
    'question_type' => 'short_answer',
    'question_text' => 'What is the acceptance answer?',
    'answer' => '42',
    'points' => 10,
    'status' => 'published',
], $headers), [201], 'quiz publication workflow');
$quizAttempt = expect(callApi($kernel, '/api/v1/workflows/quizzes/attempts/start', 'POST', [
    'quiz_id' => $quiz['data']['quiz']['id'],
    'student_id' => $studentId,
    'enrollment_id' => $lmsEnrollment['data']['enrollment']['id'],
], $headers), [201], 'quiz attempt start workflow');
$quizSubmission = expect(callApi($kernel, '/api/v1/workflows/quizzes/attempts/submit', 'POST', [
    'attempt_id' => $quizAttempt['data']['attempt']['id'],
    'answer' => '42',
], $headers), [201], 'quiz submission workflow');
$quizResult = expect(callApi($kernel, '/api/v1/workflows/quizzes/submissions/evaluate', 'POST', [
    'submission_id' => $quizSubmission['data']['submission']['id'],
], $headers), [201], 'quiz evaluation workflow');
if ((float) ($quizResult['data']['result']['score'] ?? 0) !== 10.0) exit("FAIL quiz evaluation did not calculate the answer-key score.\n");
expect(callApi($kernel, '/api/v1/workflows/quizzes/results/publish', 'POST', [
    'result_version_id' => $quizResult['data']['result']['id'],
], $headers), [201], 'quiz result publication workflow');
$invoice = expect(callApi($kernel, '/api/v1/workflows/invoices', 'POST', [
    'student_id' => $studentId,
    'branch_id' => $branch,
    'invoice_number' => 'AUTO-INV-' . $suffix,
    'amount' => 1000,
    'currency' => 'MMK',
    'description' => 'Acceptance tuition',
], $headers), [201], 'invoice creation');
$invoiceId = $invoice['data']['invoice']['id'];
$discount = expect(callApi($kernel, '/api/v1/workflows/finance/discounts/apply', 'POST', [
    'invoice_id' => $invoiceId,
    'discount_code' => 'AUTO-DISCOUNT-' . $suffix,
    'discount_name' => 'Acceptance discount',
    'amount' => 100,
    'reason' => 'Acceptance finance adjustment',
], $headers), [201], 'discount application');
if ((float) ($discount['data']['invoice']['total'] ?? -1) !== 900.0) exit("FAIL discount application did not recalculate invoice total.\n");
$scholarship = expect(callApi($kernel, '/api/v1/workflows/finance/scholarships/award', 'POST', [
    'student_id' => $studentId,
    'program_code' => 'AUTO-SCHOLARSHIP-' . $suffix,
    'program_name' => 'Acceptance scholarship',
    'percentage' => 10,
    'invoice_id' => $invoiceId,
], $headers), [201], 'scholarship award and allocation');
if ((float) ($scholarship['data']['allocation']['amount'] ?? 0) !== 90.0) exit("FAIL scholarship allocation amount was not calculated.\n");
$payment = expect(callApi($kernel, '/api/v1/workflows/payments', 'POST', [
    'invoice_id' => $invoiceId,
    'amount' => 810,
    'payment_number' => 'AUTO-PAY-' . $suffix,
    'idempotency_key' => 'AUTO-IDEMP-' . $suffix,
], $headers), [201], 'payment and accounting posting');
$journal = $payment['data']['journal'] ?? null;
if (!$journal || (float) ($journal['total_debit'] ?? -1) !== (float) ($journal['total_credit'] ?? -2)) exit("FAIL accounting journal is not balanced.\n");
echo "PASS accounting journal balanced\n";
$accountingReport = expect(callApi($kernel, '/api/v1/workflows/accounting/reports', 'POST', [
    'report_type' => 'trial_balance',
    'from_date' => date('Y-m-01'),
    'to_date' => date('Y-m-t'),
], $headers), [201], 'accounting report workflow');
if (($accountingReport['data']['job']['status'] ?? null) !== 'completed' || ($accountingReport['data']['totals']['balanced'] ?? false) !== true) exit("FAIL accounting report was not generated from a balanced ledger.\n");
$refundBranch = expect(callApi($kernel, '/api/v1/modules/branches', 'POST', [
    'code' => 'AUTO-TRANSFER-BRANCH-' . $suffix,
    'name' => 'Acceptance Transfer Branch ' . $suffix,
    'status' => 'active',
], $headers), [201], 'transfer branch creation');
$refundBranchId = $refundBranch['data']['record']['id'];
$transfer = expect(callApi($kernel, '/api/v1/workflows/student-transfers/request', 'POST', [
    'student_id' => $studentId,
    'from_branch_id' => $branch,
    'to_branch_id' => $refundBranchId,
    'reason' => 'Acceptance transfer request',
], $headers), [201], 'student transfer request');
expect(callApi($kernel, '/api/v1/workflows/student-transfers/approve', 'POST', [
    'transfer_id' => $transfer['data']['transfer']['id'],
    'decision' => 'approved',
], $headers), [201], 'student transfer approval');
$refundRequest = expect(callApi($kernel, '/api/v1/workflows/refunds/request', 'POST', [
    'payment_id' => $payment['data']['payment']['id'],
    'refund_number' => 'AUTO-REFUND-' . $suffix,
    'amount' => 100,
    'reason' => 'Acceptance refund request',
], $headers), [201], 'refund request');
$refundDecision = expect(callApi($kernel, '/api/v1/workflows/refunds/approve', 'POST', [
    'refund_id' => $refundRequest['data']['refund']['id'],
    'decision' => 'approved',
], $headers), [201], 'refund approval');
$refundJournal = $refundDecision['data']['journal'] ?? null;
if (!$refundJournal || (float) ($refundJournal['total_debit'] ?? -1) !== (float) ($refundJournal['total_credit'] ?? -2)) exit("FAIL refund journal is not balanced.\n");
echo "PASS refund journal balanced\n";
$dashboard = expect(callApi($kernel, '/api/v1/dashboard/overview', 'GET', [], $headers), [200], 'dashboard aggregates');
foreach (['attendance_rate', 'academic_performance', 'notifications', 'calendar', 'enrollment_trend', 'finance_trend'] as $metric) {
    if (!array_key_exists($metric, $dashboard['data'] ?? [])) exit("FAIL dashboard aggregates missing {$metric}.\n");
}
$analytics = expect(callApi($kernel, '/api/v1/analytics/executive', 'GET', [], $headers), [200], 'executive analytics');
if (($analytics['data']['scope']['tenant_id'] ?? null) !== $tenant || ($analytics['data']['provider']['configured'] ?? true) !== false) exit("FAIL executive analytics scope/provider contract.\n");
expect(callApi($kernel, '/api/v1/workflows/cms/pages/publish', 'POST', [
    'slug' => 'acceptance-' . strtolower($suffix),
    'title' => 'Acceptance page',
    'content' => 'Published by the acceptance test.',
], $headers), [201], 'CMS publication');
$announcement = expect(callApi($kernel, '/api/v1/workflows/communication/announcements/publish', 'POST', [
    'branch_id' => $branch,
    'announcement_type' => 'general',
    'title' => 'Acceptance announcement',
    'body' => 'This announcement was published by the acceptance workflow.',
    'audience_type' => 'tenant',
    'publish_now' => true,
], $headers), [201], 'announcement publication workflow');
$recipientId = $announcement['data']['recipient_ids'][0] ?? '';
if ($recipientId === '') exit("FAIL announcement publication did not create a recipient.\n");
$notifications = expect(callApi($kernel, '/api/v1/portal/notifications', 'GET', [], $headers), [200], 'portal notification inbox');
$notificationId = $notifications['data']['notifications']['data'][0]['id'] ?? '';
if ($notificationId === '') exit("FAIL portal notification inbox returned no notification.\n");
expect(callApi($kernel, '/api/v1/portal/notifications/' . $notificationId . '/read', 'POST', [], $headers), [200], 'notification acknowledgement state');
expect(callApi($kernel, '/api/v1/portal/announcements/acknowledge', 'POST', ['recipient_id' => $recipientId], $headers), [201], 'announcement recipient acknowledgement');
$message = expect(callApi($kernel, '/api/v1/communication/messages', 'POST', [
    'recipient_user_id' => $me['data']['user']['id'],
    'body' => 'Acceptance direct message',
    'client_message_id' => 'AUTO-MESSAGE-' . $suffix,
    'title' => 'Acceptance conversation',
], $headers), [201], 'direct message send');
expect(callApi($kernel, '/api/v1/communication/conversations/' . $message['data']['conversation']['id'] . '/messages', 'GET', [], $headers), [200], 'conversation message retrieval');
expect(callApi($kernel, '/api/v1/communication/messages/report', 'POST', [
    'message_id' => $message['data']['message']['id'],
    'reason' => 'Acceptance moderation report',
], $headers), [201], 'message moderation report');
expect(callApi($kernel, '/api/v1/communication/campaigns', 'POST', [
    'name' => 'Acceptance campaign',
    'channel' => 'in_app',
    'title' => 'Acceptance campaign title',
    'body' => 'Acceptance campaign body',
    'user_ids' => [$me['data']['user']['id']],
], $headers), [201], 'notification campaign workflow');
expect(callApi($kernel, '/api/v1/portal/overview', 'GET', ['portal_type' => 'teacher', 'branch_id' => $branch], $headers), [200], 'portal overview');
expect(callApi($kernel, '/api/v1/portal/service-requests', 'POST', [
    'portal_type' => 'teacher',
    'service_type' => 'support',
    'subject' => 'Acceptance support request',
    'description' => 'Created by the acceptance workflow.',
], $headers), [201], 'portal service request');
expect(callApi($kernel, '/api/v1/modules/announcements', 'POST', [
    'branch_id' => $branch,
    'announcement_type' => 'general',
    'status' => 'draft',
], $headers), [201], 'generic module audit attribution');
$intake = expect(callApi($kernel, '/api/v1/workflows/admissions/setup', 'POST', [
    'branch_id' => $branch,
    'code' => 'AUTO-INTAKE-' . $suffix,
    'name' => 'Acceptance Intake',
], $headers), [201], 'admission intake setup');
$application = expect(callApi($kernel, '/api/v1/public/admissions/applications', 'POST', [
    'tenant_slug' => 'educore-test-school',
    'intake_id' => $intake['data']['intake']['id'],
    'branch_id' => $branch,
    'name' => 'Acceptance Applicant',
    'email' => strtolower('applicant-' . $suffix . '@example.com'),
    'requested_level' => 'Acceptance Grade',
]), [201], 'public admission application');
$applicationId = $application['data']['application']['id'];
expect(callApi($kernel, '/api/v1/workflows/admissions/review', 'POST', [
    'application_id' => $applicationId,
    'outcome' => 'approved',
    'internal_notes' => 'Acceptance review completed.',
], $headers), [201], 'admission review');
expect(callApi($kernel, '/api/v1/workflows/admissions/approve', 'POST', [
    'application_id' => $applicationId,
    'decision' => 'admitted',
    'reason' => 'Acceptance approval.',
], $headers), [201], 'admission approval');
expect(callApi($kernel, '/api/v1/workflows/admissions/convert', 'POST', [
    'application_id' => $applicationId,
    'student_identifier' => 'AUTO-ADM-' . $suffix,
    'academic_year_id' => $ids['year_id'],
], $headers), [201], 'admission student conversion');

expect(callApi($kernel, '/api/v1/modules/students', 'GET', [], ['Authorization' => 'Bearer ' . $token, 'X-Tenant-Id' => '00000000-0000-0000-0000-000000000000']), [403], 'cross-tenant denial');
expect(callApi($kernel, '/api/v1/dashboard/overview', 'GET', [], ['Authorization' => 'Bearer invalid-token']), [401], 'unauthorized access denial');
expect(callApi($kernel, '/api/v1/auth/logout', 'POST', [], ['Authorization' => 'Bearer ' . $token]), [200], 'logout');
expect(callApi($kernel, '/api/v1/dashboard/overview', 'GET', [], ['Authorization' => 'Bearer ' . $token, 'X-Tenant-Id' => $tenant]), [401], 'revoked token denial');
echo "WORKFLOW ACCEPTANCE PASSED\n";
