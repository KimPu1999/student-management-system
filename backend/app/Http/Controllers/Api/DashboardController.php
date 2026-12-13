<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DashboardController
{
    public function overview(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');
        $count = static function (string $table) use ($tenantId): ?int {
            if (!Schema::hasTable($table)) return null;
            return DB::table($table)->where('tenant_id', $tenantId)->count();
        };

        return response()->json([
            'success' => true,
            'data' => [
                'students' => $count('students'),
                'branches' => $count('branches'),
                'employees' => $count('employees'),
                'guardians' => $count('guardians'),
                'attendance_today' => Schema::hasTable('attendance_records')
                    ? DB::table('attendance_records')->where('tenant_id', $tenantId)->whereDate('attendance_date', today())->count()
                    : null,
                'pending_admissions' => Schema::hasTable('admission_applications')
                    ? DB::table('admission_applications')->where('tenant_id', $tenantId)->whereIn('status', ['draft', 'submitted', 'under_review'])->count()
                    : null,
            ],
        ]);
    }
}
