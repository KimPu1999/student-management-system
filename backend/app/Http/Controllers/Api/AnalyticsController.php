<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-scoped, provider-independent analytics projections.
 *
 * This endpoint deliberately computes from authoritative transactional tables.
 * It does not imply that an external AI provider or warehouse is configured.
 */
class AnalyticsController
{
    public function executive(Request $request): JsonResponse
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $tableCount = static function (string $table) use ($tenantId): ?int {
            if (!Schema::hasTable($table)) return null;
            return DB::table($table)->where('tenant_id', $tenantId)->count();
        };
        $sum = static function (string $table, string $column, ?string $status = null) use ($tenantId): ?float {
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, $column)) return null;
            $query = DB::table($table)->where('tenant_id', $tenantId);
            if ($status !== null && Schema::hasColumn($table, 'status')) $query->where('status', $status);
            return (float) $query->sum($column);
        };

        $attendance = null;
        if (Schema::hasTable('student_attendance_records')) {
            $attendanceQuery = DB::table('student_attendance_records')->where('tenant_id', $tenantId);
            $total = (clone $attendanceQuery)->count();
            $attended = (clone $attendanceQuery)->whereIn('status', ['present', 'late', 'excused'])->count();
            $attendance = ['eligible_records' => $total, 'attended_records' => $attended, 'rate_percent' => $total > 0 ? round(($attended / $total) * 100, 2) : null];
        }

        $academic = null;
        if (Schema::hasTable('student_subject_grade_versions')) {
            $grades = DB::table('student_subject_grade_versions')->where('tenant_id', $tenantId)->whereNotNull('percentage');
            $gradedCount = (clone $grades)->count();
            $academic = ['graded_subjects' => $gradedCount, 'average_percentage' => $gradedCount > 0 ? round((float) (clone $grades)->avg('percentage'), 2) : null, 'passing_subjects' => $gradedCount > 0 ? (clone $grades)->where('percentage', '>=', 50)->count() : 0];
        }

        $insights = [];
        if (($attendance['rate_percent'] ?? null) !== null && $attendance['rate_percent'] < 75) $insights[] = ['key' => 'attendance-risk', 'severity' => 'warning', 'message' => 'Attendance is below the 75% monitoring threshold.'];
        if (($sum('invoices', 'balance') ?? 0) > 0) $insights[] = ['key' => 'outstanding-fees', 'severity' => 'info', 'message' => 'The workspace has outstanding student balances requiring follow-up.'];
        if (($academic['average_percentage'] ?? null) !== null && $academic['average_percentage'] < 50) $insights[] = ['key' => 'academic-risk', 'severity' => 'warning', 'message' => 'Average published performance is below the passing threshold.'];

        return response()->json([
            'success' => true,
            'data' => [
                'scope' => ['tenant_id' => $tenantId, 'privacy' => 'tenant_aggregated'],
                'generated_at' => now()->toIso8601String(),
                'metrics' => [
                    'students' => $tableCount('students'),
                    'teachers' => Schema::hasTable('employees') ? DB::table('employees')->where('tenant_id', $tenantId)->where('employee_classification', 'teacher')->count() : null,
                    'employees' => $tableCount('employees'),
                    'guardians' => $tableCount('guardians'),
                    'active_enrollments' => Schema::hasTable('student_enrollments') ? DB::table('student_enrollments')->where('tenant_id', $tenantId)->where('status', 'active')->count() : null,
                    'attendance' => $attendance,
                    'academic' => $academic,
                    'revenue' => $sum('payments', 'amount', 'confirmed'),
                    'outstanding_fees' => $sum('invoices', 'balance'),
                    'payroll' => $sum('payroll_entries', 'net_amount'),
                    'open_health_visits' => Schema::hasTable('clinic_visits') ? DB::table('clinic_visits')->where('tenant_id', $tenantId)->where('status', 'open')->count() : null,
                    'active_hostel_residencies' => Schema::hasTable('hostel_residencies') ? DB::table('hostel_residencies')->where('tenant_id', $tenantId)->whereIn('status', ['active', 'allocated'])->count() : null,
                ],
                'insights' => $insights,
                'provider' => ['configured' => false, 'mode' => 'transactional-analytics'],
            ],
        ]);
    }
}
