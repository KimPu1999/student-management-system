<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('user_role_assignments') || !Schema::hasColumn('user_role_assignments', 'tenant_id')) return;
        // PostgreSQL does not allow a primary-key column to become nullable.
        // Replace the legacy composite PK with equivalent partial unique
        // indexes before enabling the legitimate platform-global NULL scope.
        $primaryKey = DB::selectOne("select 1 from pg_constraint where conrelid = 'user_role_assignments'::regclass and conname = 'user_role_assignments_pkey'");
        if ($primaryKey) DB::statement('alter table user_role_assignments drop constraint user_role_assignments_pkey');
        $column = DB::selectOne("select is_nullable from information_schema.columns where table_schema = current_schema() and table_name = 'user_role_assignments' and column_name = 'tenant_id'");
        if ($column && strtoupper((string) $column->is_nullable) === 'NO') {
            DB::statement('alter table user_role_assignments alter column tenant_id drop not null');
        }
        if (Schema::hasColumn('user_role_assignments', 'branch_id')) {
            $branch = DB::selectOne("select is_nullable from information_schema.columns where table_schema = current_schema() and table_name = 'user_role_assignments' and column_name = 'branch_id'");
            if ($branch && strtoupper((string) $branch->is_nullable) === 'NO') DB::statement('alter table user_role_assignments alter column branch_id drop not null');
        }
        DB::statement('create unique index if not exists user_role_assignments_tenant_unique on user_role_assignments(user_id, role_id, tenant_id) where tenant_id is not null');
        DB::statement('create unique index if not exists user_role_assignments_platform_unique on user_role_assignments(user_id, role_id) where tenant_id is null');
    }

    public function down(): void
    {
        // Do not restore NOT NULL: platform role assignments may already exist.
    }
};
