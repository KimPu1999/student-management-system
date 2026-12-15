<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        $permissionId = DB::table('permissions')->where('name', 'school.dashboard.view')->value('id');
        if (!$permissionId) {
            $permissionId = (string) Str::uuid();
            DB::table('permissions')->insert([
                'id' => $permissionId,
                'name' => 'school.dashboard.view',
                'module' => 'school_management',
                'resource' => 'dashboard',
                'action' => 'view',
                'description' => 'View the authorized school workspace dashboard.',
                'allowed_scopes' => '{tenant,branch}',
                'implemented' => true,
            ]);
        } else {
            DB::table('permissions')->where('id', $permissionId)->update(['implemented' => true]);
        }

        $roleIds = DB::table('roles')
            ->whereIn('slug', ['school-administrator', 'principal'])
            ->whereNotNull('tenant_id')
            ->pluck('id');
        foreach ($roleIds as $roleId) {
            DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
    }

    public function down(): void
    {
        // Keep the additive permission contract during rollback; removing it
        // could revoke an existing workspace's dashboard access unexpectedly.
    }
};
