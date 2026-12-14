<?php
declare(strict_types=1);

/*
 * Opt-in acceptance test for the real Artisan administrator provisioning
 * command. Run only against the disposable PostgreSQL database used by the
 * acceptance suite; it creates one uniquely named test administrator.
 */
error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$required = ['EDUCORE_ACCEPTANCE_PASSWORD', 'EDUCORE_ACCEPTANCE_TENANT'];
foreach ($required as $name) {
    if (getenv($name) === false || getenv($name) === '') {
        echo "SKIP admin command acceptance: set EDUCORE_ACCEPTANCE_PASSWORD and EDUCORE_ACCEPTANCE_TENANT.\n";
        exit(0);
    }
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$console = $app->make(\Illuminate\Contracts\Console\Kernel::class);
$console->bootstrap();

$suffix = strtoupper(substr(bin2hex(random_bytes(6)), 0, 10));
$email = strtolower('command-admin-' . $suffix . '@example.com');
$password = 'Command-Acceptance-' . $suffix . '!';
$school = 'Command Acceptance School ' . $suffix;
$status = \Illuminate\Support\Facades\Artisan::call('educore:admin:create', [
    'email' => $email,
    '--name' => 'Command Acceptance Administrator',
    '--password' => $password,
    '--school' => $school,
]);

if ($status !== 0) exit("FAIL admin command returned status {$status}.\n");

$user = \Illuminate\Support\Facades\DB::table('users')->where('email', $email)->first();
if (!$user || !\Illuminate\Support\Facades\Hash::check($password, $user->password)) {
    exit("FAIL admin command did not persist a valid password hash.\n");
}

$tenant = \Illuminate\Support\Facades\DB::table('tenants')->where('slug', \Illuminate\Support\Str::slug($school))->first();
if (!$tenant) exit("FAIL admin command did not create the requested workspace.\n");

$member = \Illuminate\Support\Facades\DB::table('tenant_memberships')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('status', 'active')->exists();
$role = \Illuminate\Support\Facades\DB::table('roles')->where('tenant_id', $tenant->id)->where('slug', 'super-administrator')->where('status', 'active')->first();
$assignment = $role && \Illuminate\Support\Facades\DB::table('user_role_assignments')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->where('role_id', $role->id)->where('status', 'active')->exists();

if (!$member || !$role || !$assignment) exit("FAIL admin command did not persist membership and Super Administrator authorization.\n");

echo "PASS educore:admin:create provisioning (user, workspace, role, hashed password)\n";
