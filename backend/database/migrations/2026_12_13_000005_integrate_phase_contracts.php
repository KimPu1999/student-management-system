<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use App\Support\DatabaseUuid;

return new class extends Migration
{
    /**
     * The phase SQL files are the repository's existing additive schema
     * contracts. Applying them here makes Laravel migration tracking the
     * source of truth without deleting or resetting existing records.
     */
    public function up(): void
    {
        $uuidDefault = DatabaseUuid::expression();
        $structuralContracts = [
            'schema.sql',
            'phase-03-tenancy.sql',
            'phase-04-authorization.sql',
            'phase-02-auth.sql',
            'phase-05-dashboard.sql',
            'phase-07-academics.sql',
            'phase-08-employees.sql',
            'phase-09-guardians.sql',
            'phase-10-attendance.sql',
            'phase-11-timetable.sql',
            'phase-12-examinations.sql',
            'phase-13-grading.sql',
            'phase-14-lms.sql',
            'phase-15-assignments.sql',
            'phase-16-finance.sql',
            'phase-17-accounting.sql',
            'phase-18-hr-payroll.sql',
            'phase-19-library.sql',
            'phase-20-transport.sql',
            'phase-21-hostel.sql',
            'phase-22-operations.sql',
            'phase-23-communications.sql',
            'phase-24-portals.sql',
            'phase-25-website-admissions.sql',
            'phase-26-mobile.sql',
            'phase-27-analytics-ai.sql',
        ];

        $permissionCatalogs = [
            'phase-04-permission-catalog.sql',
            'phase-06-permission-catalog.sql',
            'phase-07-permission-catalog.sql',
            'phase-08-permission-catalog.sql',
            'phase-09-permission-catalog.sql',
            'phase-10-permission-catalog.sql',
            'phase-11-permission-catalog.sql',
            'phase-12-permission-catalog.sql',
            'phase-13-permission-catalog.sql',
            'phase-14-permission-catalog.sql',
            'phase-15-permission-catalog.sql',
            'phase-16-permission-catalog.sql',
            'phase-17-permission-catalog.sql',
            'phase-18-permission-catalog.sql',
            'phase-19-permission-catalog.sql',
            'phase-20-permission-catalog.sql',
            'phase-21-permission-catalog.sql',
            'phase-22-permission-catalog.sql',
            'phase-23-permission-catalog.sql',
            'phase-24-permission-catalog.sql',
            'phase-25-permission-catalog.sql',
            'phase-26-permission-catalog.sql',
            'phase-27-permission-catalog.sql',
        ];

        foreach ([...$structuralContracts, ...$permissionCatalogs] as $contract) {
            $path = database_path($contract);
            if (!File::exists($path)) {
                throw new RuntimeException("Missing database contract: {$contract}");
            }

            $sql = trim(File::get($path));
            if ($sql !== '') {
                // Phase SQL predates restricted PostgreSQL roles. Keep the
                // additive contracts, but remove extension installation from
                // the raw batch and use the transaction-safe UUID expression.
                $sql = preg_replace('/CREATE EXTENSION IF NOT EXISTS pgcrypto;?/i', '', $sql) ?? $sql;
                $sql = preg_replace('/CREATE SCHEMA IF NOT EXISTS analytics;?/i', '', $sql) ?? $sql;
                $sql = str_replace('gen_random_uuid()', $uuidDefault, $sql);
                DB::unprepared($sql);
            }

            // The recovered core migration predates the phase-06 composite
            // tenant foreign keys. Add the required key before that contract
            // is applied; this is additive and cannot alter row values.
            if ($contract === 'phase-05-dashboard.sql') {
                DB::statement('CREATE UNIQUE INDEX IF NOT EXISTS students_id_tenant_unique ON students(id, tenant_id)');
                $phaseSix = database_path('phase-06-students.sql');
                $phaseSixSql = File::get($phaseSix);
                $phaseSixSql = preg_replace('/CREATE EXTENSION IF NOT EXISTS pgcrypto;?/i', '', $phaseSixSql) ?? $phaseSixSql;
                $phaseSixSql = preg_replace('/CREATE SCHEMA IF NOT EXISTS analytics;?/i', '', $phaseSixSql) ?? $phaseSixSql;
                DB::unprepared(str_replace('gen_random_uuid()', $uuidDefault, $phaseSixSql));
            }
        }
    }

    /**
     * The contracts are additive and may contain existing production data.
     * A destructive rollback would violate the recovery safety requirement.
     */
    public function down(): void
    {
        throw new LogicException('Phase contract rollback requires a reviewed, data-preserving migration plan.');
    }
};
