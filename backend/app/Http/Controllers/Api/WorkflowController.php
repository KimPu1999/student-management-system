<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Explicit, transactional workflows for the cross-module acceptance path.
 *
 * The module registry remains useful for ordinary table-backed administration,
 * but these operations coordinate multiple contracts and therefore must not be
 * implemented as independent generic inserts.
 */
class WorkflowController
{
    public function academicSetup(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'year_code' => ['required', 'string', 'max:30'],
            'year_name' => ['required', 'string', 'max:120'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'year_status' => ['sometimes', Rule::in(['draft', 'active', 'closed'])],
            'grade_code' => ['required', 'string', 'max:50'],
            'grade_name' => ['required', 'string', 'max:120'],
            'class_code' => ['required', 'string', 'max:60'],
            'class_name' => ['required', 'string', 'max:160'],
            'subject_code' => ['required', 'string', 'max:60'],
            'subject_name' => ['required', 'string', 'max:160'],
            'section_code' => ['nullable', 'string', 'max:30'],
            'section_name' => ['nullable', 'string', 'max:100'],
        ]);

        $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();

        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $educationLevel = $this->ensure('education_levels', [
                'tenant_id' => $tenantId,
                'code' => 'GENERAL',
            ], [
                'name' => 'General Education',
                'status' => 'active',
            ]);
            $grade = $this->ensure('grade_levels', [
                'tenant_id' => $tenantId,
                'code' => $data['grade_code'],
            ], [
                'education_level_id' => $educationLevel->id,
                'name' => $data['grade_name'],
                'sequence' => 1,
                'status' => 'active',
            ]);
            $year = $this->ensure('academic_years', [
                'tenant_id' => $tenantId,
                'code' => $data['year_code'],
            ], [
                'name' => $data['year_name'],
                'scope_type' => 'tenant',
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'status' => $data['year_status'] ?? 'draft',
                'created_by' => $userId,
            ]);
            $period = $this->ensure('academic_periods', [
                'tenant_id' => $tenantId,
                'academic_year_id' => $year->id,
                'code' => 'TERM-1',
            ], [
                'type' => 'term',
                'name' => 'Term 1',
                'sequence' => 1,
                'start_date' => $data['start_date'],
                'end_date' => $data['end_date'],
                'status' => 'active',
            ]);
            $subject = $this->ensure('subjects', [
                'tenant_id' => $tenantId,
                'code' => $data['subject_code'],
            ], [
                'name' => $data['subject_name'],
                'subject_type' => 'core',
                'credits' => 1,
                'weekly_periods' => 1,
                'status' => 'active',
            ]);
            $class = $this->ensure('academic_classes', [
                'tenant_id' => $tenantId,
                'academic_year_id' => $year->id,
                'branch_id' => $data['branch_id'],
                'code' => $data['class_code'],
            ], [
                'grade_id' => $grade->id,
                'name' => $data['class_name'],
                'capacity' => 40,
                'status' => 'active',
            ]);
            $classSubject = $this->ensure('class_subjects', [
                'tenant_id' => $tenantId,
                'class_id' => $class->id,
                'subject_id' => $subject->id,
            ], ['status' => 'active']);
            $section = $this->ensure('class_sections', [
                'tenant_id' => $tenantId,
                'class_id' => $class->id,
                'code' => $data['section_code'] ?? 'A',
            ], [
                'name' => $data['section_name'] ?? 'Section A',
                'capacity' => 40,
                'status' => 'active',
            ]);
            $sectionSubject = $this->ensure('section_subjects', [
                'tenant_id' => $tenantId,
                'section_id' => $section->id,
                'class_subject_id' => $classSubject->id,
            ], []);

            return compact('year', 'period', 'grade', 'subject', 'class', 'section', 'classSubject', 'sectionSubject');
        });

        return response()->json(['success' => true, 'message' => 'Academic structure created.', 'data' => $this->ids($result)], 201);
    }

    public function enroll(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'branch_id' => ['required', 'uuid'],
            'academic_year_id' => ['required', 'uuid'],
            'status' => ['sometimes', Rule::in(['pending_academic_assignment', 'active', 'completed', 'withdrawn'])],
        ]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $this->tenantRecord('academic_years', $data['academic_year_id'], $tenantId);

        $enrollment = DB::transaction(function () use ($data, $tenantId): object {
            $where = ['tenant_id' => $tenantId, 'student_id' => $data['student_id'], 'academic_year_id' => $data['academic_year_id']];
            return $this->ensure('student_enrollments', $where, [
                'branch_id' => $data['branch_id'],
                'status' => $data['status'] ?? 'active',
            ]);
        });

        return response()->json(['success' => true, 'message' => 'Student enrollment saved.', 'data' => ['enrollment' => $enrollment]], 201);
    }

    public function markAttendance(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'enrollment_id' => ['required', 'uuid'],
            'branch_id' => ['required', 'uuid'],
            'service_date' => ['required', 'date'],
            'status' => ['required', Rule::in(['present', 'absent', 'late', 'excused', 'on_leave', 'half_day', 'unmarked'])],
            'class_id' => ['nullable', 'uuid'],
            'section_id' => ['nullable', 'uuid'],
            'subject_id' => ['nullable', 'uuid'],
            'attendance_credit' => ['nullable', 'numeric', 'min:0', 'max:1'],
        ]);
        $enrollment = $this->tenantRecord('student_enrollments', $data['enrollment_id'], $tenantId);
        abort_if((string) $enrollment->student_id !== (string) $data['student_id'], 422, 'Enrollment does not belong to the selected student.');
        $this->tenantRecord('branches', $data['branch_id'], $tenantId);

        $record = DB::transaction(function () use ($data, $tenantId, $request): object {
            $sessionQuery = DB::table('attendance_sessions')->where('tenant_id', $tenantId)->where('branch_id', $data['branch_id'])->whereDate('service_date', $data['service_date'])->where('session_type', 'daily');
            if (!empty($data['class_id'])) $sessionQuery->where('class_id', $data['class_id']);
            $session = $sessionQuery->first();
            if (!$session) {
                $sessionId = $this->insert('attendance_sessions', [
                    'tenant_id' => $tenantId,
                    'branch_id' => $data['branch_id'],
                    'academic_year_id' => $this->nullableExisting('academic_classes', $data['class_id'] ?? null, $tenantId),
                    'class_id' => $data['class_id'] ?? null,
                    'section_id' => $data['section_id'] ?? null,
                    'subject_id' => $data['subject_id'] ?? null,
                    'service_date' => $data['service_date'],
                    'session_type' => 'daily',
                    'status' => 'submitted',
                    'created_by' => $request->user()->getAuthIdentifier(),
                ]);
                $session = DB::table('attendance_sessions')->where('id', $sessionId)->first();
            }
            $credit = $data['attendance_credit'] ?? match ($data['status']) {
                'present' => 1,
                'late', 'half_day' => 0.5,
                default => 0,
            };
            $values = [
                'session_id' => $session->id,
                'tenant_id' => $tenantId,
                'student_id' => $data['student_id'],
                'enrollment_id' => $data['enrollment_id'],
                'service_date' => $data['service_date'],
                'status' => $data['status'],
                'attendance_credit' => $credit,
                'recording_method' => 'manual',
                'approval_status' => 'approved',
                'recorded_by' => $request->user()->getAuthIdentifier(),
                'updated_at' => now(),
            ];
            $existing = DB::table('student_attendance_records')->where('session_id', $session->id)->where('student_id', $data['student_id'])->first();
            if ($existing) {
                DB::table('student_attendance_records')->where('id', $existing->id)->update($values);
                return DB::table('student_attendance_records')->where('id', $existing->id)->first();
            }
            $values['id'] = (string) Str::uuid();
            $values['created_at'] = now();
            DB::table('student_attendance_records')->insert($values);
            return DB::table('student_attendance_records')->where('id', $values['id'])->first();
        });

        return response()->json(['success' => true, 'message' => 'Attendance recorded.', 'data' => ['record' => $record]], 201);
    }

    public function createExamination(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'academic_year_id' => ['required', 'uuid'],
            'subject_id' => ['required', 'uuid'],
            'student_id' => ['required', 'uuid'],
            'enrollment_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:200'],
            'total_marks' => ['required', 'numeric', 'gt:0'],
            'duration_minutes' => ['required', 'integer', 'gt:0'],
        ]);
        foreach ([['branches', $data['branch_id']], ['academic_years', $data['academic_year_id']], ['subjects', $data['subject_id']], ['students', $data['student_id']], ['student_enrollments', $data['enrollment_id']]] as [$table, $id]) $this->tenantRecord($table, $id, $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();

        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $type = $this->ensure('examination_types', ['tenant_id' => $tenantId, 'code' => 'UNIT'], ['name' => 'Unit examination', 'category' => 'academic', 'default_duration_minutes' => $data['duration_minutes'], 'default_delivery_method' => 'in_person', 'status' => 'active']);
            $group = $this->ensure('examination_groups', ['tenant_id' => $tenantId, 'academic_year_id' => $data['academic_year_id'], 'code' => $data['code']], ['name' => $data['name'], 'status' => 'active']);
            $exam = $this->ensure('examinations', ['tenant_id' => $tenantId, 'branch_id' => $data['branch_id'], 'group_id' => $group->id, 'name' => $data['name']], ['type_id' => $type->id, 'academic_year_id' => $data['academic_year_id'], 'delivery_method' => 'in_person', 'total_marks' => $data['total_marks'], 'duration_minutes' => $data['duration_minutes'], 'status' => 'published', 'created_by' => $userId]);
            $examSubject = $this->ensure('examination_subjects', ['tenant_id' => $tenantId, 'examination_id' => $exam->id, 'subject_id' => $data['subject_id']], ['total_marks' => $data['total_marks'], 'duration_minutes' => $data['duration_minutes'], 'status' => 'published']);
            $registration = $this->ensure('examination_registrations', ['tenant_id' => $tenantId, 'examination_subject_id' => $examSubject->id, 'student_id' => $data['student_id']], ['examination_id' => $exam->id, 'enrollment_id' => $data['enrollment_id'], 'status' => 'registered', 'eligibility_status' => 'eligible', 'source' => 'manual']);
            return compact('exam', 'examSubject', 'registration');
        });

        return response()->json(['success' => true, 'message' => 'Examination and registration saved.', 'data' => $this->ids($result)], 201);
    }

    public function recordResult(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'enrollment_id' => ['required', 'uuid'],
            'academic_year_id' => ['required', 'uuid'],
            'subject_id' => ['required', 'uuid'],
            'section_id' => ['required', 'uuid'],
            'class_subject_id' => ['required', 'uuid'],
            'score' => ['required', 'numeric', 'min:0'],
            'maximum_score' => ['required', 'numeric', 'gt:0'],
        ]);
        foreach ([['students', $data['student_id']], ['student_enrollments', $data['enrollment_id']], ['academic_years', $data['academic_year_id']], ['subjects', $data['subject_id']]] as [$table, $id]) $this->tenantRecord($table, $id, $tenantId);
        $percentage = min(100, ((float) $data['score'] / (float) $data['maximum_score']) * 100);
        $gradeCode = $percentage >= 80 ? 'A' : ($percentage >= 70 ? 'B' : ($percentage >= 60 ? 'C' : ($percentage >= 50 ? 'D' : 'F')));
        $gpa = round(min(4, $percentage / 25), 4);

        $result = DB::transaction(function () use ($data, $tenantId, $percentage, $gradeCode, $gpa, $request): array {
            $this->ensure('section_subjects', [
                'tenant_id' => $tenantId,
                'section_id' => $data['section_id'],
                'class_subject_id' => $data['class_subject_id'],
            ], []);
            $subjectEnrollment = $this->ensure('student_subject_enrollments', [
                'tenant_id' => $tenantId,
                'student_enrollment_id' => $data['enrollment_id'],
                'section_id' => $data['section_id'],
                'class_subject_id' => $data['class_subject_id'],
            ], ['status' => 'active']);
            $subjectGrade = $this->ensure('student_subject_grades', [
                'tenant_id' => $tenantId,
                'student_id' => $data['student_id'],
                'subject_enrollment_id' => $subjectEnrollment->id,
                'academic_year_id' => $data['academic_year_id'],
                'academic_period_id' => null,
            ], ['enrollment_id' => $data['enrollment_id'], 'subject_id' => $data['subject_id'], 'status' => 'calculated']);
            $version = $this->ensure('student_subject_grade_versions', ['subject_grade_id' => $subjectGrade->id, 'version' => 1], [
                'tenant_id' => $tenantId,
                'score' => $data['score'],
                'maximum_score' => $data['maximum_score'],
                'percentage' => $percentage,
                'grade_code' => $gradeCode,
                'grade_point' => $gpa,
                'credits' => 1,
                'quality_points' => $gpa,
                'status' => 'calculated',
            ]);
            $academicResult = $this->ensure('student_academic_results', [
                'tenant_id' => $tenantId,
                'student_id' => $data['student_id'],
                'enrollment_id' => $data['enrollment_id'],
                'academic_year_id' => $data['academic_year_id'],
                'academic_period_id' => null,
            ], ['status' => 'calculated', 'current_version' => 1]);
            $resultVersion = $this->ensure('student_result_versions', ['result_id' => $academicResult->id, 'version' => 1], [
                'tenant_id' => $tenantId,
                'total_credits' => 1,
                'earned_credits' => 1,
                'total_quality_points' => $gpa,
                'gpa' => $gpa,
                'status' => 'calculated',
            ]);
            $this->ensure('student_gpa_snapshots', ['tenant_id' => $tenantId, 'student_id' => $data['student_id'], 'academic_year_id' => $data['academic_year_id'], 'academic_period_id' => null], [
                'result_version_id' => $resultVersion->id,
                'gpa' => $gpa,
            ]);
            return compact('subjectGrade', 'version', 'academicResult', 'resultVersion');
        });

        return response()->json(['success' => true, 'message' => 'Academic result calculated.', 'data' => ['percentage' => $percentage, 'grade_code' => $gradeCode, 'gpa' => $gpa, ...$this->ids($result)]], 201);
    }

    public function createInvoice(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'branch_id' => ['nullable', 'uuid'],
            'invoice_number' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'currency' => ['required', 'string', 'size:3'],
            'description' => ['required', 'string', 'max:255'],
        ]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        if (!empty($data['branch_id'])) $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $invoice = DB::transaction(function () use ($data, $tenantId): object {
            $this->ensureCurrency($data['currency']);
            $account = $this->ensure('billing_accounts', ['tenant_id' => $tenantId, 'student_id' => $data['student_id'], 'currency' => strtoupper($data['currency'])], ['branch_id' => $data['branch_id'] ?? null, 'account_number' => 'BA-' . strtoupper(substr((string) Str::uuid(), 0, 12)), 'status' => 'active']);
            $invoice = $this->ensure('invoices', ['tenant_id' => $tenantId, 'invoice_number' => $data['invoice_number']], ['branch_id' => $data['branch_id'] ?? null, 'billing_account_id' => $account->id, 'currency' => strtoupper($data['currency']), 'subtotal' => $data['amount'], 'discount_total' => 0, 'total' => $data['amount'], 'balance' => $data['amount'], 'status' => 'issued']);
            $this->ensure('invoice_items', ['tenant_id' => $tenantId, 'invoice_id' => $invoice->id, 'description' => $data['description']], ['quantity' => 1, 'unit_amount' => $data['amount'], 'amount' => $data['amount'], 'currency' => strtoupper($data['currency'])]);
            return $invoice;
        });

        return response()->json(['success' => true, 'message' => 'Invoice created.', 'data' => ['invoice' => $invoice]], 201);
    }

    public function recordPayment(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'invoice_id' => ['required', 'uuid'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_number' => ['required', 'string', 'max:100'],
            'idempotency_key' => ['required', 'string', 'max:160'],
            'method_code' => ['sometimes', 'string', 'max:60'],
        ]);
        $payment = DB::transaction(function () use ($data, $tenantId, $request): object {
            $invoice = DB::table('invoices')->where('tenant_id', $tenantId)->where('id', $data['invoice_id'])->lockForUpdate()->first();
            abort_if(!$invoice, 404, 'Invoice not found.');
            $existing = DB::table('payments')->where('tenant_id', $tenantId)->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) return $existing;
            abort_if((float) $data['amount'] > (float) $invoice->balance, 422, 'Payment exceeds the outstanding invoice balance.');
            $currency = (string) $invoice->currency;
            $method = $this->ensure('payment_methods', ['tenant_id' => $tenantId, 'code' => $data['method_code'] ?? 'CASH'], ['name' => 'Cash', 'method_type' => 'cash', 'status' => 'active']);
            $paymentId = $this->insert('payments', ['tenant_id' => $tenantId, 'billing_account_id' => $invoice->billing_account_id, 'payment_method_id' => $method->id, 'payment_number' => $data['payment_number'], 'amount' => $data['amount'], 'currency' => $currency, 'status' => 'confirmed', 'confirmed_at' => now(), 'idempotency_key' => $data['idempotency_key']]);
            $this->insert('payment_allocations', ['tenant_id' => $tenantId, 'payment_id' => $paymentId, 'invoice_id' => $invoice->id, 'amount' => $data['amount'], 'currency' => $currency]);
            $newBalance = max(0, (float) $invoice->balance - (float) $data['amount']);
            DB::table('invoices')->where('id', $invoice->id)->update(['balance' => $newBalance, 'status' => $newBalance == 0.0 ? 'paid' : 'partially_paid']);
            $this->insert('receipts', ['tenant_id' => $tenantId, 'payment_id' => $paymentId, 'receipt_number' => 'RC-' . $data['payment_number'], 'amount' => $data['amount'], 'currency' => $currency, 'status' => 'issued']);
            $this->postPaymentJournal($tenantId, $paymentId, (float) $data['amount'], $currency, $request->user()->getAuthIdentifier());
            return DB::table('payments')->where('id', $paymentId)->first();
        });

        return response()->json(['success' => true, 'message' => 'Payment confirmed and allocated.', 'data' => ['payment' => $payment]], 201);
    }

    public function publishPage(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:180'],
            'title' => ['required', 'string', 'max:240'],
            'content' => ['required', 'string', 'max:20000'],
            'page_type' => ['sometimes', 'string', 'max:50'],
        ]);
        $userId = (string) $request->user()->getAuthIdentifier();
        $page = DB::transaction(function () use ($data, $tenantId, $userId): object {
            $website = $this->ensure('school_websites', ['tenant_id' => $tenantId], ['platform_slug' => 'educore', 'publication_status' => 'published']);
            $page = $this->ensure('cms_pages', ['tenant_id' => $tenantId, 'website_id' => $website->id, 'slug' => $data['slug']], ['page_type' => $data['page_type'] ?? 'content', 'status' => 'published']);
            $translation = $this->ensure('cms_page_translations', ['tenant_id' => $tenantId, 'page_id' => $page->id, 'locale' => 'en'], ['title' => $data['title'], 'summary' => null]);
            $version = $this->ensure('cms_page_versions', ['tenant_id' => $tenantId, 'page_id' => $page->id, 'version' => 1], ['status' => 'published', 'created_by' => $userId, 'published_at' => now()]);
            $this->ensure('cms_page_blocks', ['tenant_id' => $tenantId, 'page_version_id' => $version->id, 'locale' => 'en', 'display_order' => 1], ['block_key' => 'body', 'block_type' => 'rich_text', 'payload' => json_encode(['content' => $data['content']], JSON_THROW_ON_ERROR)]);
            $this->ensure('cms_publications', ['tenant_id' => $tenantId, 'page_version_id' => $version->id], ['published_by' => $userId, 'published_at' => now(), 'status' => 'published']);
            return $page;
        });
        return response()->json(['success' => true, 'message' => 'Website page published.', 'data' => ['page' => $page]], 201);
    }

    public function createCourse(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:80'],
            'slug' => ['required', 'string', 'max:180'],
            'title_en' => ['required', 'string', 'max:200'],
            'title_my' => ['nullable', 'string', 'max:200'],
            'short_description' => ['nullable', 'string', 'max:1000'],
            'course_type' => ['required', 'string', 'max:40'],
            'difficulty' => ['nullable', 'string', 'max:30'],
            'status' => ['sometimes', Rule::in(['draft', 'published', 'archived'])],
            'visibility' => ['sometimes', Rule::in(['private', 'catalog', 'public'])],
        ]);
        $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $course = DB::transaction(function () use ($data, $tenantId, $userId): object {
            $course = $this->ensure('lms_courses', ['tenant_id' => $tenantId, 'code' => $data['code']], [
                'branch_id' => $data['branch_id'], 'slug' => $data['slug'], 'title_en' => $data['title_en'], 'title_my' => $data['title_my'] ?? null,
                'short_description' => $data['short_description'] ?? null, 'course_type' => $data['course_type'], 'difficulty' => $data['difficulty'] ?? null,
                'status' => $data['status'] ?? 'draft', 'visibility' => $data['visibility'] ?? 'private', 'enrollment_policy' => 'assigned',
            ]);
            $version = $this->ensure('lms_course_versions', ['tenant_id' => $tenantId, 'course_id' => $course->id, 'version' => 1], ['status' => 'draft', 'change_summary' => 'Initial course version', 'effective_from' => now()]);
            return (object) ['course' => $course, 'version' => $version, 'created_by' => $userId];
        });
        return response()->json(['success' => true, 'message' => 'Course created with an initial version.', 'data' => ['course' => $course->course, 'version' => $course->version]], 201);
    }

    public function createLesson(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'course_id' => ['required', 'uuid'],
            'stable_code' => ['required', 'string', 'max:80'],
            'slug' => ['required', 'string', 'max:180'],
            'lesson_type' => ['required', 'string', 'max:40'],
            'title_en' => ['required', 'string', 'max:200'],
            'title_my' => ['nullable', 'string', 'max:200'],
            'content' => ['required', 'string', 'max:20000'],
            'estimated_minutes' => ['nullable', 'integer', 'min:1'],
            'required' => ['sometimes', 'boolean'],
        ]);
        $this->tenantRecord('lms_courses', $data['course_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $lesson = DB::transaction(function () use ($data, $tenantId, $userId): object {
            $module = $this->ensure('lms_modules', ['tenant_id' => $tenantId, 'course_id' => $data['course_id'], 'stable_code' => 'GENERAL'], ['title_en' => 'General module', 'description' => null, 'display_order' => 1, 'status' => 'active']);
            $topicCode = 'GENERAL-TOPIC-' . substr(str_replace('-', '', $data['course_id']), 0, 12);
            $topic = $this->ensure('lms_topics', ['tenant_id' => $tenantId, 'module_id' => $module->id, 'stable_code' => $topicCode], ['title_en' => 'General topic', 'description' => null, 'display_order' => 1, 'status' => 'active']);
            $lesson = $this->ensure('lms_lessons', ['tenant_id' => $tenantId, 'course_id' => $data['course_id'], 'stable_code' => $data['stable_code']], [
                'topic_id' => $topic->id, 'slug' => $data['slug'], 'lesson_type' => $data['lesson_type'], 'title_en' => $data['title_en'], 'title_my' => $data['title_my'] ?? null,
                'estimated_minutes' => $data['estimated_minutes'] ?? null, 'required' => $data['required'] ?? true, 'status' => 'draft',
            ]);
            $version = $this->ensure('lms_lesson_versions', ['tenant_id' => $tenantId, 'lesson_id' => $lesson->id, 'version' => 1], ['status' => 'draft', 'content_fingerprint' => hash('sha256', $data['content']), 'created_by' => $userId]);
            $this->ensure('lms_lesson_translations', ['tenant_id' => $tenantId, 'lesson_version_id' => $version->id, 'locale' => 'en'], ['title' => $data['title_en'], 'summary' => $data['content']]);
            $this->ensure('lms_lesson_blocks', ['tenant_id' => $tenantId, 'lesson_version_id' => $version->id, 'locale' => 'en', 'display_order' => 1], ['block_type' => 'rich_text', 'payload' => json_encode(['content' => $data['content']], JSON_THROW_ON_ERROR), 'accessibility' => json_encode([], JSON_THROW_ON_ERROR)]);
            return (object) ['lesson' => $lesson, 'version' => $version];
        });
        return response()->json(['success' => true, 'message' => 'Lesson created with a draft version.', 'data' => ['lesson' => $lesson->lesson, 'version' => $lesson->version]], 201);
    }

    public function admissionSetup(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:160'],
        ]);
        $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $intake = DB::transaction(function () use ($data, $tenantId, $request): object {
            $values = ['name' => $data['name'], 'status' => 'open', 'created_by' => $request->user()->getAuthIdentifier()];
            if (Schema::hasColumn('admission_intakes', 'public_visible')) $values['public_visible'] = true;
            if (Schema::hasColumn('admission_intakes', 'campaign_id')) {
                $website = $this->ensure('school_websites', ['tenant_id' => $tenantId], ['platform_slug' => 'educore', 'publication_status' => 'published']);
                $campaign = $this->ensure('admission_campaigns', ['tenant_id' => $tenantId, 'code' => 'WF-CAMPAIGN'], ['website_id' => $website->id, 'name' => 'Workflow admissions', 'status' => 'active']);
                $values['campaign_id'] = $campaign->id;
            }
            $intake = $this->ensure('admission_intakes', ['tenant_id' => $tenantId, 'code' => $data['code']], $values);
            if (Schema::hasTable('admission_intake_branches')) {
                $this->ensure('admission_intake_branches', ['tenant_id' => $tenantId, 'intake_id' => $intake->id, 'branch_id' => $data['branch_id']], []);
            }
            return $intake;
        });
        return response()->json(['success' => true, 'message' => 'Admission intake opened.', 'data' => ['intake' => $intake]], 201);
    }

    public function publicIntakes(Request $request): JsonResponse
    {
        $data = $request->validate(['tenant_slug' => ['required', 'string', 'max:100']]);
        $tenant = DB::table('tenants')->where('slug', $data['tenant_slug'])->where('status', 'active')->first();
        abort_if(!$tenant, 404, 'School workspace not found.');
        $query = DB::table('admission_intakes')->where('tenant_id', $tenant->id)->whereNotIn('status', ['archived', 'closed']);
        if (Schema::hasColumn('admission_intakes', 'public_visible')) $query->where('public_visible', true);
        return response()->json(['success' => true, 'data' => ['intakes' => $query->orderBy('name')->get()]]);
    }

    public function submitAdmission(Request $request): JsonResponse
    {
        $data = $request->validate([
            'tenant_slug' => ['required', 'string', 'max:100'],
            'intake_id' => ['required', 'uuid'],
            'branch_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:200'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:80'],
            'requested_level' => ['nullable', 'string', 'max:80'],
        ]);
        $tenant = DB::table('tenants')->where('slug', $data['tenant_slug'])->where('status', 'active')->first();
        abort_if(!$tenant, 404, 'School workspace not found.');
        $application = DB::transaction(function () use ($data, $tenant): object {
            $intake = DB::table('admission_intakes')->where('tenant_id', $tenant->id)->where('id', $data['intake_id'])->first();
            abort_if(!$intake, 404, 'Admission intake not found.');
            $branch = DB::table('branches')->where('tenant_id', $tenant->id)->where('id', $data['branch_id'])->first();
            abort_if(!$branch, 422, 'The selected branch is not part of this school workspace.');
            $applicationNumber = 'APP-' . strtoupper(substr((string) Str::uuid(), 0, 10));
            if (Schema::hasColumn('admission_applications', 'applicant_id')) {
                $applicant = $this->insert('applicant_profiles', ['tenant_id' => $tenant->id, 'applicant_number' => 'AP-' . strtoupper(substr((string) Str::uuid(), 0, 10)), 'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null, 'status' => 'active']);
                $id = $this->insert('admission_applications', ['tenant_id' => $tenant->id, 'applicant_id' => $applicant, 'intake_id' => $data['intake_id'], 'application_number' => $applicationNumber, 'status' => 'submitted', 'submitted_at' => now()]);
            } else {
                $id = $this->insert('admission_applications', ['tenant_id' => $tenant->id, 'branch_id' => $data['branch_id'], 'intake_id' => $data['intake_id'], 'application_reference' => $applicationNumber, 'status' => 'submitted', 'submitted_at' => now(), 'applicant_email' => $data['email'], 'requested_level' => $data['requested_level'] ?? null, 'source' => 'online']);
            }
            return DB::table('admission_applications')->where('id', $id)->first();
        });
        return response()->json(['success' => true, 'message' => 'Online admission submitted.', 'data' => ['application' => $application]], 201);
    }

    private function postPaymentJournal(string $tenantId, string $paymentId, float $amount, string $currency, string $userId): object
    {
        $book = $this->ensure('accounting_books', ['tenant_id' => $tenantId, 'code' => 'MAIN'], ['name' => 'Main accounting book', 'currency' => $currency, 'status' => 'active']);
        $assetType = $this->ensure('account_types', ['tenant_id' => $tenantId, 'code' => 'ASSET'], ['name' => 'Asset', 'normal_balance' => 'debit']);
        $yearCode = now()->format('Y');
        $fiscalYear = $this->ensure('fiscal_years', ['tenant_id' => $tenantId, 'book_id' => $book->id, 'code' => $yearCode], ['starts_on' => now()->startOfYear()->toDateString(), 'ends_on' => now()->endOfYear()->toDateString(), 'status' => 'open']);
        $period = $this->ensure('accounting_periods', ['tenant_id' => $tenantId, 'fiscal_year_id' => $fiscalYear->id, 'code' => now()->format('Y-m')], ['starts_on' => now()->startOfMonth()->toDateString(), 'ends_on' => now()->endOfMonth()->toDateString(), 'status' => 'open']);
        $cash = $this->ensure('chart_of_accounts', ['tenant_id' => $tenantId, 'book_id' => $book->id, 'code' => '1000'], ['account_type_id' => $assetType->id, 'name' => 'Cash', 'currency' => $currency, 'status' => 'active', 'is_postable' => true]);
        $receivable = $this->ensure('chart_of_accounts', ['tenant_id' => $tenantId, 'book_id' => $book->id, 'code' => '1100'], ['account_type_id' => $assetType->id, 'name' => 'Accounts receivable', 'currency' => $currency, 'status' => 'active', 'is_postable' => true]);
        $journal = $this->ensure('journal_entries', ['tenant_id' => $tenantId, 'source_type' => 'payment', 'source_id' => $paymentId], ['book_id' => $book->id, 'period_id' => $period->id, 'journal_number' => 'PAY-' . $paymentId, 'business_date' => now()->toDateString(), 'currency' => $currency, 'status' => 'posted', 'total_debit' => $amount, 'total_credit' => $amount, 'posted_at' => now(), 'posted_by' => $userId]);
        $this->ensure('journal_entry_lines', ['tenant_id' => $tenantId, 'journal_id' => $journal->id, 'line_no' => 1], ['account_id' => $cash->id, 'description' => 'Confirmed student payment', 'debit' => $amount, 'credit' => 0, 'currency' => $currency, 'dimensions' => json_encode([], JSON_THROW_ON_ERROR)]);
        $this->ensure('journal_entry_lines', ['tenant_id' => $tenantId, 'journal_id' => $journal->id, 'line_no' => 2], ['account_id' => $receivable->id, 'description' => 'Reduce student receivable', 'debit' => 0, 'credit' => $amount, 'currency' => $currency, 'dimensions' => json_encode([], JSON_THROW_ON_ERROR)]);
        return $journal;
    }

    private function ensureCurrency(string $currency): void
    {
        $code = strtoupper($currency);
        if (!DB::table('finance_currencies')->where('code', $code)->exists()) {
            DB::table('finance_currencies')->insert(['code' => $code, 'name' => $code === 'MMK' ? 'Myanmar Kyat' : $code, 'symbol' => $code === 'MMK' ? 'K' : $code, 'precision' => 2, 'rounding_policy' => 'half_up', 'active' => true]);
        }
    }

    private function ensure(string $table, array $where, array $values): object
    {
        $query = DB::table($table);
        foreach ($where as $column => $value) $value === null ? $query->whereNull($column) : $query->where($column, $value);
        $existing = $query->first();
        if ($existing) return $existing;
        $id = (string) Str::uuid();
        $record = [...$where, ...$values];
        if (Schema::hasColumn($table, 'id')) $record['id'] = $id;
        if (Schema::hasColumn($table, 'created_at') && !array_key_exists('created_at', $record)) $record['created_at'] = now();
        if (Schema::hasColumn($table, 'updated_at') && !array_key_exists('updated_at', $record)) $record['updated_at'] = now();
        DB::table($table)->insert($record);
        $lookup = DB::table($table);
        foreach ($where as $column => $value) $value === null ? $lookup->whereNull($column) : $lookup->where($column, $value);
        return $lookup->first();
    }

    private function insert(string $table, array $values): string
    {
        $id = (string) Str::uuid();
        if (Schema::hasColumn($table, 'id')) $values['id'] = $id;
        if (Schema::hasColumn($table, 'created_at') && !array_key_exists('created_at', $values)) $values['created_at'] = now();
        if (Schema::hasColumn($table, 'updated_at') && !array_key_exists('updated_at', $values)) $values['updated_at'] = now();
        DB::table($table)->insert($values);
        return $id;
    }

    private function tenant(Request $request): string
    {
        return (string) $request->attributes->get('tenant_id');
    }

    private function tenantRecord(string $table, string $id, string $tenantId): object
    {
        $record = DB::table($table)->where('id', $id)->where('tenant_id', $tenantId)->first();
        abort_if(!$record, 422, "The selected {$table} record is not in this workspace.");
        return $record;
    }

    private function nullableExisting(string $table, ?string $id, string $tenantId): ?string
    {
        if (!$id || !Schema::hasColumn($table, 'id')) return null;
        return DB::table($table)->where('id', $id)->where('tenant_id', $tenantId)->value('academic_year_id') ?: null;
    }

    private function ids(array $records): array
    {
        return collect($records)->filter(fn ($record): bool => isset($record->id))->mapWithKeys(fn ($record, $key) => [$key . '_id' => $record->id])->all();
    }
}
