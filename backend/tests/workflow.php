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
$acceptanceIp = '198.51.100.' . ((hexdec(substr($suffix, 0, 2)) % 200) + 1);

function callApi($kernel, string $path, string $method, array $payload = [], array $headers = []): array
{
    global $app, $acceptanceIp;
    if ($app->bound('auth')) $app->make('auth')->forgetGuards();
    $server = [
        'HTTP_ACCEPT' => 'application/json',
        // Keep repeated local runs isolated from the public-contact throttle
        // while preserving the production rate limiter itself.
        'REMOTE_ADDR' => $acceptanceIp,
        // Request::create receives the payload as request parameters in this
        // in-process test; form encoding keeps Laravel's input bag populated.
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
    ];
    foreach ($headers as $key => $value) $server['HTTP_' . strtoupper(str_replace('-', '_', $key))] = $value;
    $request = \Illuminate\Http\Request::create('http://localhost' . $path, $method, $payload, [], [], $server);
    $response = $kernel->handle($request);
    $content = $response->getContent();
    $body = is_string($content) ? (json_decode($content, true) ?: []) : [];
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
$portalEmail = strtolower('portal-teacher-' . $suffix . '@example.com');
$portalUserId = (string) \Illuminate\Support\Str::uuid();
$teacherRole = \Illuminate\Support\Facades\DB::table('roles')->where('tenant_id', $tenant)->where('slug', 'teacher')->first();
if (!$teacherRole) {
    $teacherRoleId = (string) \Illuminate\Support\Str::uuid();
    \Illuminate\Support\Facades\DB::table('roles')->insert(['id' => $teacherRoleId, 'tenant_id' => $tenant, 'name' => 'Teacher', 'slug' => 'teacher', 'scope_type' => 'tenant', 'status' => 'active', 'created_by' => $me['data']['user']['id']]);
    $teacherRole = \Illuminate\Support\Facades\DB::table('roles')->where('id', $teacherRoleId)->first();
}
$invitedEmail = strtolower('invited-registration-' . $suffix . '@example.com');
$invitation = expect(callApi($kernel, '/api/v1/workflows/invitations', 'POST', [
    'name' => 'Acceptance Invited Teacher',
    'email' => $invitedEmail,
    'role_id' => $teacherRole->id,
], $headers), [201], 'tenant user invitation creation');
$invitationToken = $invitation['data']['invitation_token'] ?? '';
if (!preg_match('/^[a-f0-9]{64}$/', $invitationToken)) exit("FAIL invitation token was not a 64-character opaque token.\n");
$registered = expect(callApi($kernel, '/api/v1/auth/register', 'POST', [
    'name' => 'Acceptance Invited Teacher',
    'email' => $invitedEmail,
    'password' => 'Invite26!x',
    'password_confirmation' => 'Invite26!x',
    'invitation_token' => $invitationToken,
]), [201], 'invited user registration');
$registeredUserId = (string) ($registered['data']['user']['id'] ?? '');
if ($registeredUserId === '' || !\Illuminate\Support\Facades\DB::table('tenant_memberships')->where('tenant_id', $tenant)->where('user_id', $registeredUserId)->where('status', 'active')->exists() || !\Illuminate\Support\Facades\DB::table('user_role_assignments')->where('tenant_id', $tenant)->where('user_id', $registeredUserId)->where('role_id', $teacherRole->id)->where('status', 'active')->exists()) {
    exit("FAIL invited registration did not persist tenant membership and role assignment.\n");
}
expect(callApi($kernel, '/api/v1/auth/token', 'POST', ['email' => $invitedEmail, 'password' => 'Invite26!x', 'device_name' => 'invitation-gate-test']), [403], 'unverified invited login denial');
expect(callApi($kernel, '/api/v1/auth/register', 'POST', [
    'name' => 'Replay Attempt',
    'email' => strtolower('replay-' . $suffix . '@example.com'),
    'password' => 'Replay26!x',
    'password_confirmation' => 'Replay26!x',
    'invitation_token' => $invitationToken,
]), [422], 'one-time invitation replay denial');
$selfRegistrationEmail = strtolower('workspace-request-' . $suffix . '@example.com');
expect(callApi($kernel, '/api/v1/auth/registration-requests', 'POST', [
    'full_name' => 'Acceptance Workspace Request',
    'email' => $selfRegistrationEmail,
    'password' => 'WorkReq26!x',
    'password_confirmation' => 'WorkReq26!x',
    'organization_name' => 'Acceptance Requested School',
    'country' => 'Myanmar',
    'contact_number' => '+959000000000',
    'terms_accepted' => '1',
    'privacy_acknowledged' => '1',
]), [202], 'self-registration request');
expect(callApi($kernel, '/api/v1/auth/registration-requests', 'POST', [
    'full_name' => 'Duplicate Workspace Request',
    'email' => $selfRegistrationEmail,
    'password' => 'WorkReq26!x',
    'password_confirmation' => 'WorkReq26!x',
    'organization_name' => 'Duplicate Requested School',
    'country' => 'Myanmar',
    'terms_accepted' => '1',
    'privacy_acknowledged' => '1',
]), [422], 'duplicate self-registration email denial');
$selfRequest = \Illuminate\Support\Facades\DB::table('registration_requests')->where('email', $selfRegistrationEmail)->latest('created_at')->first();
if (!$selfRequest || $selfRequest->status !== 'pending_email_verification' || !\Illuminate\Support\Facades\Hash::check('WorkReq26!x', $selfRequest->password_hash) || \Illuminate\Support\Facades\DB::table('users')->where('email', $selfRegistrationEmail)->exists()) {
    exit("FAIL self-registration request did not remain pending with a hashed password and no user access.\n");
}
\Illuminate\Support\Facades\DB::table('users')->insert(['id' => $portalUserId, 'name' => 'Acceptance Teacher Portal', 'email' => $portalEmail, 'password' => \Illuminate\Support\Facades\Hash::make('Portal-Only-2026!'), 'email_verified_at' => now(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
\Illuminate\Support\Facades\DB::table('tenant_memberships')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant, 'user_id' => $portalUserId, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
\Illuminate\Support\Facades\DB::table('user_role_assignments')->insert(['user_id' => $portalUserId, 'role_id' => $teacherRole->id, 'tenant_id' => $tenant, 'status' => 'active', 'assigned_by' => $me['data']['user']['id']]);
$portalLogin = expect(callApi($kernel, '/api/v1/auth/token', 'POST', ['email' => $portalEmail, 'password' => 'Portal-Only-2026!', 'device_name' => 'portal-role-test']), [200], 'teacher portal role login');
$portalHeaders = ['Authorization' => 'Bearer ' . ($portalLogin['data']['token'] ?? ''), 'X-Tenant-Id' => $tenant];
expect(callApi($kernel, '/api/v1/portal/overview', 'GET', ['portal_type' => 'teacher'], $portalHeaders), [200], 'teacher portal role access');
expect(callApi($kernel, '/api/v1/portal/overview', 'GET', ['portal_type' => 'student'], $portalHeaders), [403], 'portal role boundary denial');
$catalog = expect(callApi($kernel, '/api/v1/modules', 'GET', [], $headers), [200], 'permission-aware module catalog');
$catalogItems = array_merge(...array_map(static fn (array $group): array => $group['items'] ?? [], $catalog['data']['groups'] ?? []));
$branchModule = current(array_filter($catalogItems, static fn (array $item): bool => ($item['key'] ?? null) === 'branches'));
if (($branchModule['available'] ?? false) !== true) exit("FAIL permission-aware module catalog did not expose branches.\n");
$schoolModule = current(array_filter($catalogItems, static fn (array $item): bool => ($item['key'] ?? null) === 'schools'));
if (($schoolModule['available'] ?? false) !== true) exit("FAIL organization catalog did not expose the tenant-scoped Schools page.\n");
$tenantModule = current(array_filter($catalogItems, static fn (array $item): bool => ($item['key'] ?? null) === 'tenants'));
if (($tenantModule['available'] ?? false) !== true || ($tenantModule['read_only'] ?? false) !== true) exit("FAIL organization catalog did not expose privileged read-only Tenants page.\n");
$aiModule = current(array_filter($catalogItems, static fn (array $item): bool => ($item['key'] ?? null) === 'ai-assistant'));
if (($aiModule['available'] ?? true) !== false) exit("FAIL module catalog exposed provider-dependent AI assistant as available.\n");
expect(callApi($kernel, '/api/v1/modules/ai-assistant', 'GET', [], $headers), [501], 'provider-dependent AI module unavailable state');
$catalogSmokeCount = 0;
foreach ($catalogItems as $catalogItem) {
    $moduleKey = (string) ($catalogItem['key'] ?? '');
    if ($moduleKey === '') continue;
    $catalogSmokeCount++;
    $expectedStatuses = ($catalogItem['available'] ?? false) ? [200] : [501];
    $moduleResponse = callApi($kernel, '/api/v1/modules/' . $moduleKey, 'GET', [], $headers);
    [$moduleStatus, $moduleBody] = $moduleResponse;
    if (!in_array($moduleStatus, $expectedStatuses, true)) {
        exit("FAIL catalog module smoke {$moduleKey}: HTTP {$moduleStatus} " . json_encode($moduleBody) . "\n");
    }
}
echo "PASS full catalog module smoke ({$catalogSmokeCount} modules)\n";
$examinationModule = current(array_filter($catalogItems, static fn (array $item): bool => ($item['key'] ?? null) === 'examinations'));
if (($examinationModule['available'] ?? false) === true) {
    expect(callApi($kernel, '/api/v1/modules/examinations?q=60', 'GET', [], $headers), [200], 'typed PostgreSQL module search');
}
$viewOnlyUserId = (string) \Illuminate\Support\Str::uuid();
$viewOnlyRoleId = (string) \Illuminate\Support\Str::uuid();
$viewOnlyEmail = strtolower('view-only-' . $suffix . '@example.com');
\Illuminate\Support\Facades\DB::table('users')->insert(['id' => $viewOnlyUserId, 'name' => 'Acceptance View Only', 'email' => $viewOnlyEmail, 'password' => \Illuminate\Support\Facades\Hash::make('View-Only-2026!'), 'email_verified_at' => now(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
\Illuminate\Support\Facades\DB::table('tenant_memberships')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant, 'user_id' => $viewOnlyUserId, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
\Illuminate\Support\Facades\DB::table('roles')->insert(['id' => $viewOnlyRoleId, 'tenant_id' => $tenant, 'name' => 'Acceptance View Only', 'slug' => 'acceptance-view-only-' . strtolower($suffix), 'scope_type' => 'tenant', 'status' => 'active', 'created_by' => $me['data']['user']['id']]);
foreach (['platform.dashboard.view', 'school.branches.view'] as $permissionName) {
    $permission = \Illuminate\Support\Facades\DB::table('permissions')->where('name', $permissionName)->first();
    if (!$permission) exit("FAIL view-only authorization fixture missing {$permissionName}.\n");
    \Illuminate\Support\Facades\DB::table('role_permissions')->insert(['role_id' => $viewOnlyRoleId, 'permission_id' => $permission->id]);
}
\Illuminate\Support\Facades\DB::table('user_role_assignments')->insert(['user_id' => $viewOnlyUserId, 'role_id' => $viewOnlyRoleId, 'tenant_id' => $tenant, 'status' => 'active', 'assigned_by' => $me['data']['user']['id']]);
$viewOnlyLogin = expect(callApi($kernel, '/api/v1/auth/token', 'POST', ['email' => $viewOnlyEmail, 'password' => 'View-Only-2026!', 'device_name' => 'view-only-test']), [200], 'view-only role login');
$viewOnlyHeaders = ['Authorization' => 'Bearer ' . ($viewOnlyLogin['data']['token'] ?? ''), 'X-Tenant-Id' => $tenant];
$viewOnlyCatalog = expect(callApi($kernel, '/api/v1/modules', 'GET', [], $viewOnlyHeaders), [200], 'view-only module catalog');
$viewOnlyItems = array_merge(...array_map(static fn (array $group): array => $group['items'] ?? [], $viewOnlyCatalog['data']['groups'] ?? []));
$viewOnlyBranch = current(array_filter($viewOnlyItems, static fn (array $item): bool => ($item['key'] ?? null) === 'branches'));
if (($viewOnlyBranch['read_only'] ?? false) !== true || ($viewOnlyBranch['can_manage'] ?? true) !== false) exit("FAIL view-only catalog exposed branch write controls.\n");
expect(callApi($kernel, '/api/v1/modules/branches', 'GET', [], $viewOnlyHeaders), [200], 'view-only branch module read');
expect(callApi($kernel, '/api/v1/modules/branches', 'POST', ['code' => 'DENIED-' . $suffix, 'name' => 'Denied branch'], $viewOnlyHeaders), [403], 'view-only branch module write denial');
expect(callApi($kernel, '/api/v1/workflows/attendance', 'POST', [], $viewOnlyHeaders), [403], 'view-only workflow write denial');
expect(callApi($kernel, '/api/v1/students', 'GET', [], $viewOnlyHeaders), [403], 'view-only student route denial');
expect(callApi($kernel, '/api/v1/communication/messages', 'POST', [], $viewOnlyHeaders), [403], 'view-only communication route denial');
expect(callApi($kernel, '/api/v1/analytics/executive', 'GET', [], $viewOnlyHeaders), [403], 'view-only analytics route denial');
$viewOnlyDashboard = expect(callApi($kernel, '/api/v1/dashboard/overview', 'GET', [], $viewOnlyHeaders), [200], 'view-only dashboard read');
if (count($viewOnlyDashboard['data']['quick_actions'] ?? []) !== 0) exit("FAIL view-only dashboard exposed write quick actions.\n");
$analyticsUserId = (string) \Illuminate\Support\Str::uuid();
$analyticsRoleId = (string) \Illuminate\Support\Str::uuid();
$analyticsEmail = strtolower('analytics-only-' . $suffix . '@example.com');
\Illuminate\Support\Facades\DB::table('users')->insert(['id' => $analyticsUserId, 'name' => 'Acceptance Analytics Only', 'email' => $analyticsEmail, 'password' => \Illuminate\Support\Facades\Hash::make('Analytics-Only-2026!'), 'email_verified_at' => now(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
\Illuminate\Support\Facades\DB::table('tenant_memberships')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant, 'user_id' => $analyticsUserId, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
\Illuminate\Support\Facades\DB::table('roles')->insert(['id' => $analyticsRoleId, 'tenant_id' => $tenant, 'name' => 'Acceptance Analytics Only', 'slug' => 'acceptance-analytics-only-' . strtolower($suffix), 'scope_type' => 'tenant', 'status' => 'active', 'created_by' => $me['data']['user']['id']]);
$analyticsPermission = \Illuminate\Support\Facades\DB::table('permissions')->where('name', 'analytics.access')->first();
if (!$analyticsPermission) exit("FAIL analytics access permission fixture missing.\n");
\Illuminate\Support\Facades\DB::table('role_permissions')->insert(['role_id' => $analyticsRoleId, 'permission_id' => $analyticsPermission->id]);
\Illuminate\Support\Facades\DB::table('user_role_assignments')->insert(['user_id' => $analyticsUserId, 'role_id' => $analyticsRoleId, 'tenant_id' => $tenant, 'status' => 'active', 'assigned_by' => $me['data']['user']['id']]);
$analyticsLogin = expect(callApi($kernel, '/api/v1/auth/token', 'POST', ['email' => $analyticsEmail, 'password' => 'Analytics-Only-2026!', 'device_name' => 'analytics-access-test']), [200], 'analytics access role login');
$analyticsHeaders = ['Authorization' => 'Bearer ' . ($analyticsLogin['data']['token'] ?? ''), 'X-Tenant-Id' => $tenant];
expect(callApi($kernel, '/api/v1/analytics/executive', 'GET', [], $analyticsHeaders), [200], 'analytics module access permission');
$schoolRows = expect(callApi($kernel, '/api/v1/modules/schools', 'GET', [], $headers), [200], 'school profile lookup');
$schoolProfile = $schoolRows['data']['rows']['data'][0] ?? null;
$schoolPayload = [
    'legal_name' => 'EDUCORE Acceptance School ' . $suffix,
    'school_type' => 'private',
    'email' => 'school-' . strtolower($suffix) . '@example.com',
    'phone' => '0900000000',
    'city' => 'Yangon',
    'address' => 'Acceptance campus',
];
if ($schoolProfile) {
    expect(callApi($kernel, '/api/v1/modules/schools/' . ($schoolProfile['tenant_id'] ?? $tenant), 'PATCH', $schoolPayload, $headers), [200], 'school profile update');
} else {
    expect(callApi($kernel, '/api/v1/modules/schools', 'POST', $schoolPayload, $headers), [201], 'school profile creation');
}
$branchModuleData = expect(callApi($kernel, '/api/v1/modules/branches', 'GET', [], $headers), [200], 'schema-backed module field metadata');
$branchFields = $branchModuleData['data']['field_meta'] ?? [];
$branchField = static fn (string $name): ?array => current(array_filter($branchFields, static fn (array $field): bool => ($field['name'] ?? null) === $name)) ?: null;
if (($branchField('code')['required'] ?? false) !== true || ($branchField('name')['required'] ?? false) !== true || (int) ($branchField('code')['max_length'] ?? 0) !== 50) {
    exit("FAIL schema-backed module field metadata did not describe branch constraints.\n");
}

expect(callApi($kernel, '/api/v1/modules/branches', 'POST', [
    'code' => 'INVALID-BRANCH-' . $suffix,
], $headers), [422], 'schema validation for missing required module field');
expect(callApi($kernel, '/api/v1/modules/branches', 'POST', [
    'code' => str_repeat('X', 51),
    'name' => 'Invalid oversized branch',
], $headers), [422], 'schema validation for module field length');

$branchRecord = expect(callApi($kernel, '/api/v1/modules/branches', 'POST', [
    'code' => 'AUTO-BRANCH-' . $suffix,
    'name' => 'Acceptance Branch ' . $suffix,
    'status' => 'active',
], $headers), [201], 'branch creation');
$branch = $branchRecord['data']['record']['id'] ?? $branch;
$secondaryBranchRecord = expect(callApi($kernel, '/api/v1/modules/branches', 'POST', [
    'code' => 'SECONDARY-' . $suffix,
    'name' => 'Secondary Branch ' . $suffix,
    'status' => 'active',
], $headers), [201], 'secondary branch creation');
$secondaryBranch = $secondaryBranchRecord['data']['record']['id'] ?? '';
if ($secondaryBranch === '') exit("FAIL secondary branch creation did not return an id.\n");

$employee = expect(callApi($kernel, '/api/v1/modules/employees', 'POST', [
    'employee_identifier' => 'AUTO-EMP-' . $suffix,
    'full_name' => 'Acceptance Teacher ' . $suffix,
    'employee_classification' => 'teacher',
    'employment_type' => 'full_time',
    'status' => 'active',
], $headers), [201], 'teacher creation');
$employeeId = $employee['data']['record']['id'];
expect(callApi($kernel, '/api/v1/workflows/portal/account-links', 'POST', [
    'portal_type' => 'teacher',
    'user_id' => $portalUserId,
    'employee_id' => $employeeId,
], $headers), [201], 'teacher portal account link');
expect(callApi($kernel, '/api/v1/portal/overview', 'GET', ['portal_type' => 'teacher'], $portalHeaders), [200], 'linked teacher portal overview');
expect(callApi($kernel, '/api/v1/portal/sync-status', 'GET', ['portal_type' => 'teacher'], $portalHeaders), [200], 'linked teacher portal sync status');
expect(callApi($kernel, '/api/v1/portal/resources/notifications', 'GET', ['portal_type' => 'teacher'], $portalHeaders), [200], 'linked teacher portal notifications');
expect(callApi($kernel, '/api/v1/portal/resources/teacher-attendance', 'GET', ['portal_type' => 'teacher'], $portalHeaders), [200], 'linked teacher portal attendance');
expect(callApi($kernel, '/api/v1/portal/resources/teacher-attendance/export', 'GET', ['portal_type' => 'teacher'], $portalHeaders), [200], 'linked teacher portal attendance export');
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
$branchHeaders = [...$headers, 'X-Branch-Id' => $branch];
$branchScopedStudents = expect(callApi($kernel, '/api/v1/modules/students', 'GET', [], $branchHeaders), [200], 'branch-scoped module read');
if (!in_array($studentId, array_map(static fn (array $row): string => (string) ($row['id'] ?? ''), $branchScopedStudents['data']['rows']['data'] ?? []), true)) exit("FAIL branch-scoped module read omitted the selected branch student.\n");
expect(callApi($kernel, '/api/v1/modules/students', 'POST', [
    'branch_id' => $secondaryBranch,
    'student_identifier' => 'CONFLICTING-BRANCH-' . $suffix,
    'full_name' => 'Conflicting Branch Student ' . $suffix,
    'status' => 'active',
], $branchHeaders), [422], 'generic module branch write conflict denial');
expect(callApi($kernel, '/api/v1/modules/students', 'GET', [], [...$headers, 'X-Branch-Id' => (string) str()->uuid()]), [403], 'invalid branch context denial');
$peerStudent = expect(callApi($kernel, '/api/v1/students', 'POST', [
    'branch_id' => $branch,
    'student_identifier' => 'AUTO-PEER-' . $suffix,
    'full_name' => 'Acceptance Peer ' . $suffix,
    'status' => 'active',
    'admission_date' => date('Y-m-d'),
], $headers), [201], 'peer-review student creation');
$peerStudentId = $peerStudent['data']['student']['id'];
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
$consentTemplate = expect(callApi($kernel, '/api/v1/workflows/guardians/consent-templates', 'POST', [
    'consent_type' => 'school_trip',
    'content' => ['title' => 'Acceptance school trip consent', 'body' => 'The guardian authorizes the school trip workflow.'],
    'status' => 'published',
], $headers), [201], 'guardian consent template version');
$consent = expect(callApi($kernel, '/api/v1/workflows/guardians/consents', 'POST', [
    'student_id' => $studentId,
    'guardian_id' => $guardianId,
    'consent_type' => 'school_trip',
    'template_version_id' => $consentTemplate['data']['template']['id'],
    'decision' => 'grant',
], $headers), [201], 'guardian consent grant');
expect(callApi($kernel, '/api/v1/workflows/guardians/consents', 'POST', [
    'student_id' => $studentId,
    'guardian_id' => $guardianId,
    'consent_type' => 'school_trip',
    'consent_id' => $consent['data']['consent']['id'],
    'decision' => 'withdraw',
], $headers), [200], 'guardian consent withdrawal');
$studentDocument = expect(callApi($kernel, '/api/v1/workflows/students/documents', 'POST', [
    'student_id' => $studentId,
    'document_type' => 'identity',
    'storage_path' => 'acceptance/' . $suffix . '/student-id.pdf',
    'original_name' => 'student-id.pdf',
    'mime_type' => 'application/pdf',
    'byte_size' => 2048,
], $headers), [201], 'student document registration');
expect(callApi($kernel, '/api/v1/workflows/students/documents/review', 'POST', [
    'document_id' => $studentDocument['data']['document']['id'],
    'decision' => 'approved',
    'reason' => 'Acceptance student document verified.',
], $headers), [200], 'student document verification');
$guardianDocument = expect(callApi($kernel, '/api/v1/workflows/guardians/documents', 'POST', [
    'guardian_id' => $guardianId,
    'document_type' => 'identity',
    'storage_path' => 'acceptance/' . $suffix . '/guardian-id.pdf',
    'original_name' => 'guardian-id.pdf',
    'mime_type' => 'application/pdf',
    'byte_size' => 2048,
], $headers), [201], 'guardian document registration');
expect(callApi($kernel, '/api/v1/workflows/guardians/documents/review', 'POST', [
    'document_id' => $guardianDocument['data']['document']['id'],
    'decision' => 'approved',
    'reason' => 'Acceptance guardian document verified.',
], $headers), [200], 'guardian document verification');
$financeOnlyGuardian = expect(callApi($kernel, '/api/v1/modules/guardians', 'POST', [
    'full_name' => 'Finance Only Guardian ' . $suffix,
    'relationship_label' => 'parent',
    'email' => strtolower('finance-only-' . $suffix . '@example.com'),
    'verification_status' => 'verified',
], $headers), [201], 'finance-only guardian creation');
$financeOnlyGuardianId = $financeOnlyGuardian['data']['record']['id'];
expect(callApi($kernel, '/api/v1/workflows/guardians/link', 'POST', [
    'student_id' => $peerStudentId,
    'guardian_id' => $financeOnlyGuardianId,
    'relationship_type' => 'parent',
    'financial_access' => true,
], $headers), [201], 'finance-only guardian relationship');
$guardianPortalEmail = strtolower('portal-guardian-' . $suffix . '@example.com');
$guardianPortalUserId = (string) \Illuminate\Support\Str::uuid();
$guardianRole = \Illuminate\Support\Facades\DB::table('roles')->where('tenant_id', $tenant)->where('slug', 'guardian')->first();
if (!$guardianRole) {
    $guardianRoleId = (string) \Illuminate\Support\Str::uuid();
    \Illuminate\Support\Facades\DB::table('roles')->insert(['id' => $guardianRoleId, 'tenant_id' => $tenant, 'name' => 'Guardian', 'slug' => 'guardian', 'scope_type' => 'tenant', 'status' => 'active', 'created_by' => $me['data']['user']['id']]);
    $guardianRole = \Illuminate\Support\Facades\DB::table('roles')->where('id', $guardianRoleId)->first();
}
\Illuminate\Support\Facades\DB::table('users')->insert(['id' => $guardianPortalUserId, 'name' => 'Acceptance Guardian Portal', 'email' => $guardianPortalEmail, 'password' => \Illuminate\Support\Facades\Hash::make('Portal-Only-2026!'), 'email_verified_at' => now(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
\Illuminate\Support\Facades\DB::table('tenant_memberships')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'tenant_id' => $tenant, 'user_id' => $guardianPortalUserId, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
\Illuminate\Support\Facades\DB::table('user_role_assignments')->insert(['user_id' => $guardianPortalUserId, 'role_id' => $guardianRole->id, 'tenant_id' => $tenant, 'status' => 'active', 'assigned_by' => $me['data']['user']['id']]);
expect(callApi($kernel, '/api/v1/workflows/portal/account-links', 'POST', ['portal_type' => 'guardian', 'user_id' => $guardianPortalUserId, 'guardian_id' => $financeOnlyGuardianId], $headers), [201], 'guardian portal account link');
$guardianPortalLogin = expect(callApi($kernel, '/api/v1/auth/token', 'POST', ['email' => $guardianPortalEmail, 'password' => 'Portal-Only-2026!', 'device_name' => 'guardian-portal-role-test']), [200], 'guardian portal role login');
$guardianPortalHeaders = ['Authorization' => 'Bearer ' . ($guardianPortalLogin['data']['token'] ?? ''), 'X-Tenant-Id' => $tenant];
expect(callApi($kernel, '/api/v1/portal/overview', 'GET', ['portal_type' => 'guardian'], $guardianPortalHeaders), [200], 'guardian portal overview');
$restrictedAttendance = expect(callApi($kernel, '/api/v1/portal/resources/student-attendance', 'GET', ['portal_type' => 'guardian'], $guardianPortalHeaders), [200], 'guardian education access restriction');
if (($restrictedAttendance['data']['records'] ?? []) !== []) exit("FAIL finance-only guardian received education attendance records.\n");

$employeeAttendance = expect(callApi($kernel, '/api/v1/workflows/hr/attendance', 'POST', [
    'employee_id' => $employeeId,
    'branch_id' => $branch,
    'service_date' => date('Y-m-d'),
    'status' => 'present',
    'recorded_minutes' => 480,
], $headers), [201], 'employee attendance workflow');
$leaveRequest = expect(callApi($kernel, '/api/v1/workflows/hr/leave', 'POST', [
    'employee_id' => $employeeId,
    'starts_on' => date('Y-m-d', strtotime('+7 days')),
    'ends_on' => date('Y-m-d', strtotime('+8 days')),
    'reason' => 'Acceptance leave request',
], $headers), [201], 'leave request workflow');
expect(callApi($kernel, '/api/v1/workflows/hr/leave/review', 'POST', [
    'leave_request_id' => $leaveRequest['data']['request']['id'],
    'decision' => 'approved',
    'reason' => 'Acceptance leave approved',
], $headers), [200], 'leave approval workflow');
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
expect(callApi($kernel, '/api/v1/workflows/health/disclosures', 'POST', [
    'student_id' => $studentId,
    'disclosed_to' => $me['data']['user']['id'],
    'purpose' => 'Acceptance health disclosure audit',
], $headers), [201], 'health disclosure audit workflow');
expect(callApi($kernel, '/api/v1/workflows/facilities', 'POST', [
    'branch_id' => $branch,
    'facility_code' => 'AUTO-FACILITY-' . $suffix,
    'facility_name' => 'Acceptance Science Lab',
    'facility_type_code' => 'LAB',
    'facility_type_name' => 'Laboratory',
    'starts_at' => date(DATE_ATOM, strtotime('+1 day 09:00')),
    'ends_at' => date(DATE_ATOM, strtotime('+1 day 10:00')),
    'description' => 'Acceptance facility maintenance request',
], $headers), [201], 'facility operations workflow');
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
expect(callApi($kernel, '/api/v1/workflows/transport/inspections', 'POST', [
    'vehicle_id' => $trip['data']['vehicle']['id'],
    'inspected_on' => date('Y-m-d'),
    'result' => 'passed',
    'odometer' => 1200,
    'items' => [['item_code' => 'BRAKES', 'result' => 'passed', 'notes' => 'Acceptance inspection']],
], $headers), [201], 'transport vehicle inspection workflow');
expect(callApi($kernel, '/api/v1/workflows/transport/geofences/events', 'POST', [
    'vehicle_id' => $trip['data']['vehicle']['id'],
    'geofence_name' => 'Acceptance campus',
    'latitude' => 16.8409,
    'longitude' => 96.1735,
    'radius_meters' => 150,
    'trip_id' => $trip['data']['trip']['id'],
    'event_type' => 'enter',
    'occurred_at' => date(DATE_ATOM),
], $headers), [201], 'transport geofence workflow');
expect(callApi($kernel, '/api/v1/workflows/transport/emergency', 'POST', [
    'vehicle_id' => $trip['data']['vehicle']['id'],
    'trip_id' => $trip['data']['trip']['id'],
    'incident_type' => 'breakdown',
    'severity' => 'medium',
    'description' => 'Acceptance transport emergency',
    'escalation_type' => 'operations',
], $headers), [201], 'transport emergency workflow');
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
expect(callApi($kernel, '/api/v1/workflows/assets/assign', 'POST', [
    'asset_id' => $assetId,
    'assignee_type' => 'employee',
    'assignee_id' => $employeeId,
    'location_reference' => 'Acceptance office',
    'starts_on' => date('Y-m-d'),
    'condition_code' => 'good',
    'notes' => 'Acceptance asset assignment',
], $headers), [201], 'fixed asset assignment workflow');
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
expect(callApi($kernel, '/api/v1/workflows/hostel/leave', 'POST', [
    'residency_id' => $hostel['data']['residency']['id'],
    'starts_at' => date(DATE_ATOM, strtotime('+1 day')),
    'ends_at' => date(DATE_ATOM, strtotime('+2 days')),
    'reason' => 'Acceptance hostel leave',
    'decision' => 'approved',
    'pass_number' => 'AUTO-OUTPASS-' . $suffix,
], $headers), [201], 'hostel leave and outpass workflow');
expect(callApi($kernel, '/api/v1/workflows/hostel/visitors', 'POST', [
    'residency_id' => $hostel['data']['residency']['id'],
    'visitor_name' => 'Acceptance Visitor',
    'identity_reference' => 'AUTO-ID-' . $suffix,
    'phone' => '0900000000',
    'badge_reference' => 'AUTO-BADGE-' . $suffix,
], $headers), [201], 'hostel visitor workflow');
expect(callApi($kernel, '/api/v1/workflows/hostel/meals', 'POST', [
    'residency_id' => $hostel['data']['residency']['id'],
    'code' => 'AUTO-MEAL-' . $suffix,
    'plan_name' => 'Acceptance meal plan',
    'meals_per_day' => 3,
    'menu_date' => date('Y-m-d'),
    'meal_type' => 'dinner',
    'menu' => ['main' => 'Acceptance meal'],
    'served' => true,
], $headers), [201], 'hostel meal service workflow');
expect(callApi($kernel, '/api/v1/workflows/hostel/operations', 'POST', [
    'hostel_id' => $hostel['data']['hostel']['id'],
    'room_id' => $hostel['data']['bed']['room_id'],
    'residency_id' => $hostel['data']['residency']['id'],
    'category' => 'maintenance',
    'description' => 'Acceptance room maintenance',
    'inspection_result' => 'passed',
    'asset_code' => 'AUTO-HOSTEL-ASSET-' . $suffix,
    'asset_description' => 'Acceptance room inventory',
], $headers), [201], 'hostel operations workflow');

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
$duplicateEntry = expect(callApi($kernel, '/api/v1/workflows/timetable/entries', 'POST', [
    'timetable_version_id' => $timetable['data']['version']['id'],
    'period_id' => $timetable['data']['period']['id'],
    'section_id' => $ids['section_id'],
    'class_subject_id' => $ids['classSubject_id'],
    'teacher_employee_id' => $employeeId,
    'weekday' => 1,
    'starts_on' => date('Y-m-d', strtotime('next monday')),
], $headers), [201], 'timetable entry workflow');
$timetableConflicts = expect(callApi($kernel, '/api/v1/workflows/timetable/conflicts/detect', 'POST', [
    'timetable_version_id' => $timetable['data']['version']['id'],
], $headers), [201], 'timetable conflict detection workflow');
if (($timetableConflicts['data']['conflict_count'] ?? 0) < 1) exit("FAIL timetable conflict detection did not identify the overlapping teacher.\n");
expect(callApi($kernel, '/api/v1/workflows/timetable/conflicts/resolve', 'POST', [
    'conflict_id' => $timetableConflicts['data']['conflicts'][0]['id'],
    'status' => 'resolved',
    'reason' => 'Acceptance conflict corrected before publication',
], $headers), [200], 'timetable conflict resolution workflow');
expect(callApi($kernel, '/api/v1/workflows/timetable/publish', 'POST', [
    'timetable_version_id' => $timetable['data']['version']['id'],
    'effective_from' => date('Y-m-d', strtotime('next monday')),
], $headers), [201], 'timetable publication workflow');
$occurrence = expect(callApi($kernel, '/api/v1/workflows/timetable/occurrences', 'POST', [
    'timetable_entry_id' => $timetable['data']['entry']['id'],
    'service_date' => date('Y-m-d', strtotime('next monday')),
], $headers), [201], 'timetable occurrence workflow');
$substituteEmployee = expect(callApi($kernel, '/api/v1/modules/employees', 'POST', [
    'employee_identifier' => 'AUTO-SUB-' . $suffix,
    'full_name' => 'Acceptance Substitute ' . $suffix,
    'employee_classification' => 'teacher',
    'employment_type' => 'full_time',
    'status' => 'active',
], $headers), [201], 'substitute teacher creation');
expect(callApi($kernel, '/api/v1/workflows/timetable/exceptions', 'POST', [
    'timetable_entry_id' => $timetable['data']['entry']['id'],
    'service_date' => date('Y-m-d', strtotime('next monday')),
    'exception_type' => 'room_change',
    'replacement_entry' => ['room' => 'Acceptance Room'],
    'reason' => 'Acceptance timetable exception',
], $headers), [201], 'timetable exception workflow');
expect(callApi($kernel, '/api/v1/workflows/timetable/substitutes', 'POST', [
    'occurrence_id' => $occurrence['data']['occurrence']['id'],
    'substitute_employee_id' => $substituteEmployee['data']['record']['id'],
    'reason' => 'Acceptance substitute assignment',
], $headers), [201], 'timetable substitute workflow');

$enrollment = expect(callApi($kernel, '/api/v1/workflows/enrollments', 'POST', [
    'student_id' => $studentId,
    'branch_id' => $branch,
    'academic_year_id' => $ids['year_id'],
    'status' => 'active',
], $headers), [201], 'student enrollment');
$enrollmentId = $enrollment['data']['enrollment']['id'];
$studentAttendance = expect(callApi($kernel, '/api/v1/workflows/attendance', 'POST', [
    'student_id' => $studentId,
    'enrollment_id' => $enrollmentId,
    'branch_id' => $branch,
    'service_date' => date('Y-m-d'),
    'status' => 'absent',
], $headers), [201], 'student attendance workflow');
$attendanceRecordId = $studentAttendance['data']['record']['id'];
$correction = expect(callApi($kernel, '/api/v1/workflows/attendance/corrections', 'POST', [
    'student_record_id' => $attendanceRecordId,
    'proposed_status' => 'present',
    'attendance_credit' => 1,
    'reason' => 'Acceptance correction evidence',
], $headers), [201], 'attendance correction request workflow');
expect(callApi($kernel, '/api/v1/workflows/attendance/corrections/review', 'POST', [
    'correction_request_id' => $correction['data']['request']['id'],
    'decision' => 'approved',
    'reason' => 'Acceptance correction approved',
], $headers), [200], 'attendance correction review workflow');
expect(callApi($kernel, '/api/v1/workflows/attendance/anomalies', 'POST', [
    'student_record_id' => $attendanceRecordId,
    'anomaly_type' => 'late_correction',
], $headers), [201], 'attendance anomaly workflow');
expect(callApi($kernel, '/api/v1/workflows/attendance/locks', 'POST', [
    'scope_type' => 'student_record',
    'scope_reference' => $attendanceRecordId,
    'reason' => 'Acceptance attendance close',
], $headers), [201], 'attendance lock workflow');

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
$attendanceReport = expect(callApi($kernel, '/api/v1/workflows/attendance/reports', 'POST', [
    'report_type' => 'period_summary',
    'from_date' => date('Y-m-d', strtotime('-1 day')),
    'to_date' => date('Y-m-d'),
    'branch_id' => $branch,
], $headers), [201], 'attendance report generation');
if (($attendanceReport['data']['job']['status'] ?? '') !== 'completed' || !array_key_exists('attendance_rate', $attendanceReport['data']['summary'] ?? [])) exit("FAIL attendance report did not persist a completed summary.\n");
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
expect(callApi($kernel, '/api/v1/workflows/examinations/eligibility/review', 'POST', [
    'registration_id' => $exam['data']['registration_id'],
    'outcome' => 'eligible',
    'reason' => 'Acceptance eligibility policy passed',
], $headers), [201], 'examination eligibility review');
$examAccommodation = expect(callApi($kernel, '/api/v1/workflows/examinations/accommodations', 'POST', [
    'registration_id' => $exam['data']['registration_id'],
    'accommodation_type' => 'extra_time',
    'configuration' => json_encode(['minutes' => 10], JSON_THROW_ON_ERROR),
], $headers), [201], 'examination accommodation request');
expect(callApi($kernel, '/api/v1/workflows/examinations/accommodations/review', 'POST', [
    'accommodation_id' => $examAccommodation['data']['accommodation']['id'],
    'decision' => 'approved',
], $headers), [201], 'examination accommodation approval');
$examMakeup = expect(callApi($kernel, '/api/v1/workflows/examinations/makeup-requests', 'POST', [
    'registration_id' => $exam['data']['registration_id'],
    'reason' => 'Acceptance makeup request for traceability',
], $headers), [201], 'examination makeup request');
expect(callApi($kernel, '/api/v1/workflows/examinations/makeup-requests/review', 'POST', [
    'makeup_request_id' => $examMakeup['data']['makeup_request']['id'],
    'decision' => 'approved',
], $headers), [201], 'examination makeup approval');
$examSession = expect(callApi($kernel, '/api/v1/workflows/examinations/sessions', 'POST', [
    'examination_subject_id' => $exam['data']['examSubject_id'],
    'branch_id' => $branch,
    'service_date' => date('Y-m-d'),
], $headers), [201], 'examination session and paper preparation');
$examAttempt = expect(callApi($kernel, '/api/v1/workflows/examinations/attempts/start', 'POST', [
    'examination_session_id' => $examSession['data']['session_id'],
    'registration_id' => $exam['data']['registration_id'],
], $headers), [201], 'examination attempt start');
$attemptId = $examAttempt['data']['attempt']['id'] ?? '';
$attemptItemId = $examAttempt['data']['items'][0]['id'] ?? '';
if ($attemptId === '' || $attemptItemId === '') exit("FAIL examination attempt did not return an item.\n");
expect(callApi($kernel, '/api/v1/workflows/examinations/answers', 'POST', [
    'attempt_item_id' => $attemptItemId,
    'response' => json_encode(['answer' => 'Acceptance response'], JSON_THROW_ON_ERROR),
    'final' => '1',
], $headers), [201], 'examination answer and revision');
expect(callApi($kernel, '/api/v1/workflows/examinations/attempts/submit', 'POST', [
    'attempt_id' => $attemptId,
], $headers), [201], 'examination attempt submission');
$examEvaluation = expect(callApi($kernel, '/api/v1/workflows/examinations/evaluations', 'POST', [
    'attempt_id' => $attemptId,
    'total_marks' => 88,
    'maximum_marks' => 100,
    'markings' => [[
        'attempt_item_id' => $attemptItemId,
        'marks' => 88,
        'marking_method' => 'manual',
    ]],
], $headers), [201], 'examination evaluation');
expect(callApi($kernel, '/api/v1/workflows/examinations/evaluations/moderate', 'POST', [
    'evaluation_id' => $examEvaluation['data']['evaluation']['id'],
    'decision' => 'approved',
    'reason' => 'Acceptance examination moderation approved',
], $headers), [201], 'examination evaluation moderation');
$admitCard = expect(callApi($kernel, '/api/v1/workflows/examinations/admit-cards', 'POST', [
    'registration_id' => $exam['data']['registration_id'],
    'card_reference' => 'AUTO-CARD-' . $suffix,
], $headers), [201], 'examination admit card issuance');
$admitCardVerification = expect(callApi($kernel, '/api/v1/public/admit-cards/verify/' . $admitCard['data']['verification_token'], 'GET', [], []), [200], 'public admit-card verification');
if (($admitCardVerification['data']['verified'] ?? false) !== true || ($admitCardVerification['data']['admit_card']['card_reference'] ?? '') === '' || array_key_exists('student_id', $admitCardVerification['data']['admit_card'] ?? [])) exit("FAIL public admit-card verification exposed an invalid or private payload.\n");
expect(callApi($kernel, '/api/v1/workflows/examinations/incidents', 'POST', [
    'session_id' => $examSession['data']['session_id'],
    'registration_id' => $exam['data']['registration_id'],
    'incident_type' => 'late_arrival',
    'description' => 'Acceptance incident recorded for traceability.',
], $headers), [201], 'examination incident recording');

$resultWorkflow = expect(callApi($kernel, '/api/v1/workflows/results', 'POST', [
    'student_id' => $studentId,
    'enrollment_id' => $enrollmentId,
    'academic_year_id' => $ids['year_id'],
    'subject_id' => $ids['subject_id'],
    'section_id' => $ids['section_id'],
    'class_subject_id' => $ids['classSubject_id'],
    'score' => 88,
    'maximum_score' => 100,
], $headers), [201], 'result and GPA calculation');
expect(callApi($kernel, '/api/v1/workflows/results/moderate', 'POST', [
    'result_version_id' => $resultWorkflow['data']['resultVersion_id'],
    'decision' => 'approved',
    'reason' => 'Acceptance moderation approved',
], $headers), [201], 'result moderation workflow');
    $correction = expect(callApi($kernel, '/api/v1/workflows/results/corrections', 'POST', [
    'result_id' => $resultWorkflow['data']['academicResult_id'],
    'original_version_id' => $resultWorkflow['data']['resultVersion_id'],
    'proposed_values' => ['gpa' => 3.8, 'total_quality_points' => 3.8],
    'reason' => 'Acceptance correction approved after moderation review',
], $headers), [201], 'result correction request');
expect(callApi($kernel, '/api/v1/workflows/results/corrections/review', 'POST', [
    'correction_request_id' => $correction['data']['request']['id'],
    'decision' => 'approved',
], $headers), [201], 'result correction review');
expect(callApi($kernel, '/api/v1/workflows/results/approve', 'POST', [
    'result_id' => $resultWorkflow['data']['academicResult_id'],
    'decision' => 'approved',
    'reason' => 'Acceptance result approved',
], $headers), [201], 'result approval workflow');
expect(callApi($kernel, '/api/v1/workflows/results/lock', 'POST', [
    'result_id' => $resultWorkflow['data']['academicResult_id'],
    'reason' => 'Acceptance result close',
], $headers), [201], 'result lock workflow');
expect(callApi($kernel, '/api/v1/workflows/results/publish', 'POST', [
    'academic_year_id' => $ids['year_id'],
    'student_id' => $studentId,
], $headers), [201], 'result publication workflow');
expect(callApi($kernel, '/api/v1/workflows/academic/promotion/eligibility/review', 'POST', [
    'student_id' => $studentId,
    'from_year_id' => $ids['year_id'],
    'to_year_id' => $ids['year_id'],
    'outcome' => 'eligible',
    'reasons' => ['Acceptance result met promotion threshold.'],
], $headers), [422], 'promotion eligibility rejects same academic year');
$nextYear = expect(callApi($kernel, '/api/v1/modules/academic-years', 'POST', [
    'code' => 'AUTO-NEXT-YEAR-' . $suffix,
    'name' => 'Acceptance Next Academic Year',
    'scope_type' => 'tenant',
    'start_date' => '2027-01-01',
    'end_date' => '2027-12-31',
    'status' => 'draft',
], $headers), [201], 'next academic year fixture');
expect(callApi($kernel, '/api/v1/workflows/academic/promotion/eligibility/review', 'POST', [
    'student_id' => $studentId,
    'from_year_id' => $ids['year_id'],
    'to_year_id' => $nextYear['data']['record']['id'],
    'outcome' => 'eligible',
    'reasons' => ['Acceptance result met promotion threshold.'],
], $headers), [201], 'promotion eligibility review');
$graduationRequirement = expect(callApi($kernel, '/api/v1/workflows/academic/graduation/requirements', 'POST', [
    'name' => 'Acceptance Graduation Requirement ' . $suffix,
    'configuration' => ['minimum_gpa' => 2.0, 'minimum_credits' => 1],
], $headers), [201], 'graduation requirement configuration');
expect(callApi($kernel, '/api/v1/workflows/academic/graduation/eligibility/review', 'POST', [
    'student_id' => $studentId,
    'requirement_version_id' => $graduationRequirement['data']['version']['id'],
    'outcome' => 'eligible',
    'details' => ['gpa' => 3.8, 'credits' => 1],
], $headers), [201], 'graduation eligibility review');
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
$certificateVerification = expect(callApi($kernel, '/api/v1/public/certificates/verify/' . $certificate['data']['verification_token'], 'GET', [], []), [200], 'public certificate verification');
if (($certificateVerification['data']['verified'] ?? false) !== true || ($certificateVerification['data']['certificate']['certificate_number'] ?? '') === '' || array_key_exists('student_id', $certificateVerification['data']['certificate'] ?? [])) exit("FAIL public certificate verification exposed an invalid or private certificate payload.\n");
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
$lmsCompletion = expect(callApi($kernel, '/api/v1/workflows/lms/completions', 'POST', [
    'enrollment_id' => $lmsEnrollment['data']['enrollment']['id'],
    'evidence' => ['source' => 'acceptance'],
], $headers), [201], 'LMS completion workflow');
 $resource = expect(callApi($kernel, '/api/v1/workflows/lms/resources', 'POST', [
    'name' => 'Acceptance video resource',
    'mime_type' => 'video/mp4',
    'storage_key' => 'acceptance/' . $suffix . '/lesson.mp4',
    'size_bytes' => 1024,
    'checksum' => hash('sha256', $suffix),
    'lesson_id' => $lesson['data']['lesson']['id'],
    'media_type' => 'video',
    'duration_seconds' => 120,
    'metadata' => ['codec' => 'h264'],
], $headers), [201], 'LMS resource workflow');
expect(callApi($kernel, '/api/v1/workflows/lms/media/process', 'POST', [
    'media_asset_id' => $resource['data']['media']['id'],
    'status' => 'ready',
    'playback_manifest_key' => 'acceptance/' . $suffix . '/lesson.m3u8',
    'thumbnail_key' => 'acceptance/' . $suffix . '/lesson.jpg',
], $headers), [201], 'LMS media processing workflow');
 $creditAward = expect(callApi($kernel, '/api/v1/workflows/lms/credits/request', 'POST', [
    'completion_id' => $lmsCompletion['data']['completion']['id'],
    'student_id' => $studentId,
    'subject_id' => $ids['subject_id'],
    'credits' => 1,
], $headers), [201], 'LMS credit award request workflow');
expect(callApi($kernel, '/api/v1/workflows/lms/credits/review', 'POST', [
    'credit_request_id' => $creditAward['data']['request']['id'],
    'decision' => 'approved',
    'academic_year_id' => $ids['year_id'],
], $headers), [201], 'LMS credit award review workflow');
$certificateTypeId = $certificate['data']['certificate']['certificate_type_id'];
$lmsCertificate = expect(callApi($kernel, '/api/v1/workflows/lms/certificates/request', 'POST', [
    'completion_id' => $lmsCompletion['data']['completion']['id'],
    'student_id' => $studentId,
    'certificate_type_id' => $certificateTypeId,
], $headers), [201], 'LMS certificate request workflow');
expect(callApi($kernel, '/api/v1/workflows/lms/certificates/review', 'POST', [
    'certificate_request_id' => $lmsCertificate['data']['request']['id'],
    'decision' => 'approved',
], $headers), [201], 'LMS certificate review workflow');
expect(callApi($kernel, '/api/v1/workflows/lms/offline/manifests', 'POST', [
    'course_id' => $courseId,
    'manifest_hash' => 'AUTO-MANIFEST-' . $suffix,
    'resource_ids' => [],
    'expires_at' => date(DATE_ATOM, strtotime('+7 days')),
], $headers), [201], 'LMS offline manifest workflow');
expect(callApi($kernel, '/api/v1/workflows/lms/offline/sync', 'POST', [
    'student_id' => $studentId,
    'device_key' => 'acceptance-device-key-' . $suffix,
    'client_event_id' => 'AUTO-OFFLINE-' . $suffix,
    'event_type' => 'lesson_progress',
    'payload' => ['progress_percent' => 100],
], $headers), [201], 'LMS offline sync workflow');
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
expect(callApi($kernel, '/api/v1/workflows/assignments/attachments', 'POST', [
    'assignment_version_id' => $assignment['data']['version']['id'],
    'storage_key' => 'acceptance/' . $suffix . '/assignment.pdf',
    'filename' => 'assignment.pdf',
    'mime_type' => 'application/pdf',
    'size_bytes' => 2048,
], $headers), [201], 'assignment attachment workflow');
expect(callApi($kernel, '/api/v1/workflows/assignments/deadline-extensions', 'POST', [
    'assignment_id' => $assignment['data']['assignment']['id'],
    'student_id' => $studentId,
    'new_due_at' => date(DATE_ATOM, strtotime('+14 days')),
    'reason' => 'Acceptance accommodation',
], $headers), [201], 'assignment deadline extension workflow');
expect(callApi($kernel, '/api/v1/workflows/assignments/submission-files', 'POST', [
    'submission_version_id' => $submission['data']['version']['id'],
    'storage_key' => 'acceptance/' . $suffix . '/submission.pdf',
    'filename' => 'submission.pdf',
    'mime_type' => 'application/pdf',
    'size_bytes' => 1024,
], $headers), [201], 'assignment submission file workflow');
$rubric = expect(callApi($kernel, '/api/v1/workflows/assignments/rubrics', 'POST', [
    'name' => 'Acceptance rubric ' . $suffix,
    'criterion_label' => 'Evidence quality',
    'max_marks' => 10,
], $headers), [201], 'assignment rubric creation workflow');
expect(callApi($kernel, '/api/v1/workflows/assignments/rubrics/link', 'POST', [
    'assignment_id' => $assignment['data']['assignment']['id'],
    'rubric_id' => $rubric['data']['rubric']['id'],
    'weight' => 100,
], $headers), [201], 'assignment rubric link workflow');
expect(callApi($kernel, '/api/v1/workflows/assignments/rubrics/score', 'POST', [
    'evaluation_version_id' => $evaluation['data']['version']['id'],
    'criterion_id' => $rubric['data']['criterion']['id'],
    'score' => 9,
    'feedback' => 'Strong evidence.',
], $headers), [201], 'assignment rubric score workflow');
expect(callApi($kernel, '/api/v1/workflows/assignments/feedback', 'POST', [
    'evaluation_version_id' => $evaluation['data']['version']['id'],
    'body' => 'Acceptance feedback',
    'visibility' => 'student',
], $headers), [201], 'assignment feedback workflow');
$gradeReview = expect(callApi($kernel, '/api/v1/workflows/assignments/grade-reviews', 'POST', [
    'evaluation_id' => $evaluation['data']['evaluation']['id'],
    'reason' => 'Please review the evidence score.',
], $headers), [201], 'assignment grade review request workflow');
expect(callApi($kernel, '/api/v1/workflows/assignments/grade-reviews/decide', 'POST', [
    'grade_review_id' => $gradeReview['data']['review']['id'],
    'decision' => 'approved',
], $headers), [201], 'assignment grade review decision workflow');
$peerPolicy = expect(callApi($kernel, '/api/v1/workflows/assignments/peer-reviews/policies', 'POST', [
    'assignment_id' => $assignment['data']['assignment']['id'],
    'configuration' => ['reviews_per_submission' => 1],
], $headers), [201], 'assignment peer-review policy workflow');
$peerAllocation = expect(callApi($kernel, '/api/v1/workflows/assignments/peer-reviews/allocations', 'POST', [
    'policy_id' => $peerPolicy['data']['policy']['id'],
    'reviewer_student_id' => $peerStudentId,
    'submission_id' => $submission['data']['submission']['id'],
], $headers), [201], 'assignment peer-review allocation workflow');
expect(callApi($kernel, '/api/v1/workflows/assignments/peer-reviews/submit', 'POST', [
    'allocation_id' => $peerAllocation['data']['allocation']['id'],
    'score' => 90,
    'feedback' => 'Peer review feedback',
], $headers), [201], 'assignment peer-review submission workflow');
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
$financeReport = expect(callApi($kernel, '/api/v1/workflows/finance/reports', 'POST', [
    'report_type' => 'cash_summary',
    'from_date' => date('Y-m-01'),
    'to_date' => date('Y-m-t'),
    'branch_id' => $branch,
], $headers), [201], 'finance report generation');
if (($financeReport['data']['job']['status'] ?? null) !== 'completed' || !array_key_exists('confirmed_payment_total', $financeReport['data']['summary'] ?? [])) exit("FAIL finance report did not persist a completed summary.\n");
$accountingReconciliation = expect(callApi($kernel, '/api/v1/workflows/accounting/reconciliation', 'POST', [
    'currency' => 'MMK',
], $headers), [201], 'accounting reconciliation workflow');
if (($accountingReconciliation['data']['run']['status'] ?? null) !== 'completed' || !($accountingReconciliation['data']['totals']['balanced'] ?? false)) exit("FAIL accounting reconciliation did not complete with balanced totals.\n");
$statement = expect(callApi($kernel, '/api/v1/workflows/accounting/statements', 'POST', [
    'statement_type' => 'balance_sheet',
    'currency' => 'MMK',
], $headers), [201], 'financial statement workflow');
if (($statement['data']['snapshot']['statement_type'] ?? null) !== 'balance_sheet') exit("FAIL financial statement snapshot was not persisted.\n");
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
expect(callApi($kernel, '/api/v1/workflows/accounting/periods/close', 'POST', [
    'period_id' => $accountingReconciliation['data']['run']['period_id'],
    'reason' => 'Acceptance period close',
], $headers), [201], 'accounting period close workflow');
$dashboard = expect(callApi($kernel, '/api/v1/dashboard/overview', 'GET', [], $headers), [200], 'dashboard aggregates');
foreach (['attendance_rate', 'academic_performance', 'notifications', 'calendar', 'enrollment_trend', 'finance_trend', 'quick_actions'] as $metric) {
    if (!array_key_exists($metric, $dashboard['data'] ?? [])) exit("FAIL dashboard aggregates missing {$metric}.\n");
}
if (count($dashboard['data']['quick_actions'] ?? []) < 4) exit("FAIL dashboard quick actions contract is incomplete.\n");
$analytics = expect(callApi($kernel, '/api/v1/analytics/executive', 'GET', [], $headers), [200], 'executive analytics');
if (($analytics['data']['scope']['tenant_id'] ?? null) !== $tenant || ($analytics['data']['provider']['configured'] ?? true) !== false) exit("FAIL executive analytics scope/provider contract.\n");
expect(callApi($kernel, '/api/v1/workflows/cms/pages/publish', 'POST', [
    'slug' => 'acceptance-' . strtolower($suffix),
    'title' => 'Acceptance page',
    'content' => 'Published by the acceptance test.',
], $headers), [201], 'CMS publication');
$contact = expect(callApi($kernel, '/api/v1/public/contact', 'POST', [
    'tenant_slug' => $me['data']['memberships'][0]['slug'] ?? 'educore-test-school',
    'name' => 'Acceptance Contact',
    'email' => strtolower('contact-' . $suffix . '@example.com'),
    'subject' => 'Acceptance contact message',
    'message' => 'This tenant-scoped contact message was created by acceptance.',
], []), [201], 'tenant-scoped public contact');
if (($contact['data']['reference'] ?? '') === '') exit("FAIL tenant-scoped public contact did not return a reference.\n");
expect(callApi($kernel, '/api/v1/modules/contact-messages', 'GET', [], $headers), [200], 'tenant-scoped contact message module');
$announcement = expect(callApi($kernel, '/api/v1/workflows/communication/announcements/publish', 'POST', [
    'branch_id' => $branch,
    'announcement_type' => 'general',
    'title' => 'Acceptance announcement',
    'body' => 'This announcement was published by the acceptance workflow.',
    'audience_type' => 'tenant',
    'publish_now' => true,
], $headers), [201], 'announcement publication workflow');
$recipientId = (string) \Illuminate\Support\Facades\DB::table('announcement_recipients')
    ->whereIn('id', $announcement['data']['recipient_ids'] ?? [])
    ->where('user_id', $me['data']['user']['id'])
    ->value('id');
if ($recipientId === '') exit("FAIL announcement publication did not create a recipient.\n");
$notifications = expect(callApi($kernel, '/api/v1/portal/notifications', 'GET', [], $headers), [200], 'portal notification inbox');
$notificationId = $notifications['data']['notifications']['data'][0]['id'] ?? '';
if ($notificationId === '') exit("FAIL portal notification inbox returned no notification.\n");
expect(callApi($kernel, '/api/v1/portal/notifications/' . $notificationId . '/read', 'POST', [], $headers), [200], 'notification acknowledgement state');
expect(callApi($kernel, '/api/v1/portal/announcements/acknowledge', 'POST', ['recipient_id' => $recipientId], $headers), [201], 'announcement recipient acknowledgement');
$branchMembership = \Illuminate\Support\Facades\DB::table('branch_memberships')->updateOrInsert(['tenant_id' => $tenant, 'branch_id' => $branch, 'user_id' => $portalUserId], ['status' => 'active', 'updated_at' => now(), 'created_at' => now()]);
$branchAnnouncement = expect(callApi($kernel, '/api/v1/workflows/communication/announcements/publish', 'POST', [
    'branch_id' => $branch,
    'announcement_type' => 'branch',
    'title' => 'Branch acceptance announcement',
    'body' => 'This announcement is limited to one branch.',
    'audience_type' => 'branch',
    'audience_reference' => $branch,
    'publish_now' => true,
], $headers), [201], 'branch announcement publication workflow');
$branchRecipientIds = $branchAnnouncement['data']['recipient_ids'] ?? [];
if ($branchRecipientIds === []) exit("FAIL branch announcement did not create recipients.\n");
$branchRecipientUsers = \Illuminate\Support\Facades\DB::table('announcement_recipients')->whereIn('id', $branchRecipientIds)->pluck('user_id')->map(fn ($id): string => (string) $id)->all();
$authorizedBranchUsers = \Illuminate\Support\Facades\DB::table('branch_memberships')->where('tenant_id', $tenant)->where('branch_id', $branch)->where('status', 'active')->pluck('user_id')->map(fn ($id): string => (string) $id)->all();
if (array_diff($branchRecipientUsers, $authorizedBranchUsers) !== []) exit("FAIL branch announcement recipient escaped branch membership scope.\n");
if (in_array((string) $me['data']['user']['id'], $branchRecipientUsers, true) && !in_array((string) $me['data']['user']['id'], $authorizedBranchUsers, true)) exit("FAIL branch announcement included a tenant-only user.\n");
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
    'tenant_slug' => $me['data']['memberships'][0]['slug'] ?? 'educore-test-school',
    'intake_id' => $intake['data']['intake']['id'],
    'branch_id' => $branch,
    'name' => 'Acceptance Applicant',
    'email' => strtolower('applicant-' . $suffix . '@example.com'),
    'requested_level' => 'Acceptance Grade',
]), [201], 'public admission application');
$applicationId = $application['data']['application']['id'];
$closedIntake = expect(callApi($kernel, '/api/v1/workflows/admissions/setup', 'POST', [
    'branch_id' => $branch,
    'code' => 'CLOSED-INTAKE-' . $suffix,
    'name' => 'Closed Acceptance Intake',
], $headers), [201], 'closed intake setup');
\Illuminate\Support\Facades\DB::table('admission_intakes')->where('id', $closedIntake['data']['intake']['id'])->update(['status' => 'closed']);
$publicIntakes = expect(callApi($kernel, '/api/v1/public/admissions/intakes?tenant_slug=' . urlencode($me['data']['memberships'][0]['slug'] ?? 'educore-test-school'), 'GET', [], []), [200], 'public intake discovery');
if (in_array($closedIntake['data']['intake']['id'], array_map(static fn (array $item): string => (string) ($item['id'] ?? ''), $publicIntakes['data']['intakes'] ?? []), true)) exit("FAIL closed intake remained publicly discoverable.\n");
if (array_key_exists('tenant_id', $publicIntakes['data']['intakes'][0] ?? []) || array_key_exists('created_by', $publicIntakes['data']['intakes'][0] ?? [])) exit("FAIL public intake discovery exposed tenant or audit columns.\n");
expect(callApi($kernel, '/api/v1/public/admissions/applications', 'POST', [
    'tenant_slug' => $me['data']['memberships'][0]['slug'] ?? 'educore-test-school',
    'intake_id' => $closedIntake['data']['intake']['id'],
    'branch_id' => $branch,
    'name' => 'Closed Intake Applicant',
    'email' => strtolower('closed-' . $suffix . '@example.com'),
], []), [422], 'closed public admission intake denial');
$admissionDocument = expect(callApi($kernel, '/api/v1/workflows/admissions/documents', 'POST', [
    'application_id' => $applicationId,
    'storage_key' => 'acceptance/' . $suffix . '/birth-certificate.pdf',
    'filename' => 'birth-certificate.pdf',
    'mime_type' => 'application/pdf',
    'size_bytes' => 2048,
], $headers), [201], 'admission document registration');
expect(callApi($kernel, '/api/v1/workflows/admissions/documents/scan', 'POST', [
    'document_id' => $admissionDocument['data']['document']['id'],
    'scan_status' => 'passed',
], $headers), [201], 'admission document scan workflow');
expect(callApi($kernel, '/api/v1/workflows/admissions/documents/review', 'POST', [
    'document_id' => $admissionDocument['data']['document']['id'],
    'decision' => 'approved',
    'comments' => 'Acceptance document approved.',
], $headers), [201], 'admission document review workflow');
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
