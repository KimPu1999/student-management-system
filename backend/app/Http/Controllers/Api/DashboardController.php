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
        $countWhere = static function (string $table, string $column, array $values) use ($tenantId): ?int {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) return null;
            return DB::table($table)->where('tenant_id', $tenantId)->whereIn($column, $values)->count();
        };
        $sum = static function (string $table, string $column, ?string $status = null) use ($tenantId): ?float {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) return null;
            $query = DB::table($table)->where('tenant_id', $tenantId);
            if ($status !== null && Schema::hasColumn($table, 'status')) $query->where('status', $status);
            return (float) $query->sum($column);
        };

        return response()->json([
            'success' => true,
            'data' => [
                'students' => $count('students'),
                'branches' => $count('branches'),
                'employees' => $count('employees'),
                'teachers' => $countWhere('employees', 'employee_classification', ['teacher']),
                'guardians' => $count('guardians'),
                'active_classes' => $countWhere('academic_classes', 'status', ['active', 'published']),
                'attendance_today' => Schema::hasTable('student_attendance_records')
                    ? DB::table('student_attendance_records')->where('tenant_id', $tenantId)->whereDate('service_date', today())->count()
                    : null,
                'pending_admissions' => Schema::hasTable('admission_applications')
                    ? DB::table('admission_applications')->where('tenant_id', $tenantId)->whereIn('status', ['draft', 'submitted', 'under_review'])->count()
                    : null,
                'upcoming_examinations' => $countWhere('examinations', 'status', ['scheduled', 'published']),
                'outstanding_fees' => $sum('invoices', 'balance'),
                'total_revenue' => $sum('payments', 'amount', 'confirmed'),
                'total_expenses' => $sum('expenses', 'amount', 'paid'),
                'recent_payments' => Schema::hasTable('payments')
                    ? DB::table('payments')->where('tenant_id', $tenantId)->orderByDesc('confirmed_at')->limit(5)->get()
                    : [],
                'recent_activities' => Schema::hasTable('audit_logs')
                    ? DB::table('audit_logs')->where('tenant_id', $tenantId)->orderByDesc('created_at')->limit(8)->get()
                    : [],
            ],
        ]);
    }
}
