<?php
declare(strict_types=1);

/* Read-only verification in a fresh Laravel process. Run after workflow.php
 * against the same disposable tenant/database to prove committed records are
 * still available after the application process has ended and restarted. */
error_reporting(error_reporting() & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$tenant = getenv('EDUCORE_ACCEPTANCE_TENANT');
if ($tenant === false || $tenant === '') {
    echo "SKIP persistence acceptance: set EDUCORE_ACCEPTANCE_TENANT.\n";
    exit(0);
}

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db = \Illuminate\Support\Facades\DB::connection();

$checks = [
    'students' => 'students',
    'enrollments' => 'student_enrollments',
    'attendance' => 'student_attendance_records',
    'academic results' => 'student_academic_results',
    'invoices' => 'invoices',
    'balanced journal entries' => 'journal_entries',
    'LMS courses' => 'lms_courses',
    'admission applications' => 'admission_applications',
    'portal access events' => 'portal_access_events',
];

$failures = 0;
foreach ($checks as $label => $table) {
    try {
        $count = $db->table($table)->where('tenant_id', $tenant)->count();
        $ok = $count > 0;
        echo ($ok ? 'PASS ' : 'FAIL ') . "fresh-process {$label} persisted ({$count})\n";
        if (!$ok) $failures++;
    } catch (Throwable $exception) {
        echo "FAIL fresh-process {$label}: {$exception->getMessage()}\n";
        $failures++;
    }
}

exit($failures === 0 ? 0 : 1);
