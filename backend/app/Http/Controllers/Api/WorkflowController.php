<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Carbon;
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

    public function linkGuardian(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'guardian_id' => ['required', 'uuid'],
            'relationship_type' => ['required', 'string', 'max:80'],
            'is_primary' => ['sometimes', 'boolean'],
            'is_emergency_contact' => ['sometimes', 'boolean'],
            'pickup_authorized' => ['sometimes', 'boolean'],
            'educational_access' => ['sometimes', 'boolean'],
            'financial_access' => ['sometimes', 'boolean'],
            'consent_authority' => ['sometimes', 'boolean'],
            'user_id' => ['nullable', 'uuid'],
        ]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        $this->tenantRecord('guardians', $data['guardian_id'], $tenantId);
        if (!empty($data['user_id'])) abort_if(!DB::table('tenant_memberships')->where('tenant_id', $tenantId)->where('user_id', $data['user_id'])->where('status', 'active')->exists(), 422, 'The linked guardian user is not an active workspace member.');
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $relationship = $this->ensure('student_guardians', ['student_id' => $data['student_id'], 'guardian_id' => $data['guardian_id'], 'tenant_id' => $tenantId], [
                'relationship_type' => $data['relationship_type'], 'is_primary' => (bool) ($data['is_primary'] ?? false), 'is_emergency_contact' => (bool) ($data['is_emergency_contact'] ?? false), 'pickup_authorized' => (bool) ($data['pickup_authorized'] ?? false), 'educational_access' => (bool) ($data['educational_access'] ?? false), 'financial_access' => (bool) ($data['financial_access'] ?? false), 'consent_authority' => (bool) ($data['consent_authority'] ?? false), 'verification_status' => 'approved', 'approved_by' => $userId, 'approved_at' => now(),
            ]);
            DB::table('student_guardians')->where('student_id', $data['student_id'])->where('guardian_id', $data['guardian_id'])->where('tenant_id', $tenantId)->update([
                'relationship_type' => $data['relationship_type'], 'is_primary' => (bool) ($data['is_primary'] ?? false), 'is_emergency_contact' => (bool) ($data['is_emergency_contact'] ?? false), 'pickup_authorized' => (bool) ($data['pickup_authorized'] ?? false), 'educational_access' => (bool) ($data['educational_access'] ?? false), 'financial_access' => (bool) ($data['financial_access'] ?? false), 'consent_authority' => (bool) ($data['consent_authority'] ?? false), 'verification_status' => 'approved', 'approved_by' => $userId, 'approved_at' => now(),
            ]);
            $historyId = $this->insert('guardian_relationship_histories', ['student_id' => $data['student_id'], 'guardian_id' => $data['guardian_id'], 'tenant_id' => $tenantId, 'from_status' => null, 'to_status' => 'approved', 'reason' => 'Relationship linked by administrator', 'actor_id' => $userId]);
            $grants = [];
            foreach (['educational_access' => 'portal.education.view', 'financial_access' => 'portal.finance.view'] as $flag => $permission) {
                if (!empty($data[$flag])) $grants[] = $this->ensure('guardian_access_grants', ['guardian_id' => $data['guardian_id'], 'student_id' => $data['student_id'], 'tenant_id' => $tenantId, 'permission_key' => $permission], ['scope_type' => 'child', 'starts_at' => now(), 'expires_at' => null, 'status' => 'active', 'granted_by' => $userId]);
            }
            $accountLink = null;
            if (!empty($data['user_id'])) $accountLink = $this->ensure('guardian_account_links', ['guardian_id' => $data['guardian_id'], 'tenant_id' => $tenantId], ['user_id' => $data['user_id'], 'status' => 'verified', 'verified_at' => now(), 'revoked_at' => null, 'linked_by' => $userId]);
            return ['relationship' => DB::table('student_guardians')->where('student_id', $data['student_id'])->where('guardian_id', $data['guardian_id'])->where('tenant_id', $tenantId)->first(), 'history' => DB::table('guardian_relationship_histories')->where('id', $historyId)->first(), 'grants' => $grants, 'account_link' => $accountLink];
        });
        return response()->json(['success' => true, 'message' => 'Guardian relationship and access grants saved.', 'data' => $result], 201);
    }

    public function recordGuardianSafeguarding(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'guardian_id' => ['required', 'uuid'],
            'authority_type' => ['nullable', 'string', 'max:60'],
            'restriction_scope' => ['nullable', 'string', 'max:50'],
            'evidence_reference' => ['nullable', 'string', 'max:2000'],
            'branch_id' => ['nullable', 'uuid'],
            'pickup_person_name' => ['nullable', 'string', 'max:200'],
            'pickup_person_phone' => ['nullable', 'string', 'max:60'],
            'authorization_type' => ['nullable', 'string', 'max:30'],
            'valid_on' => ['nullable', 'date'],
        ]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        $this->tenantRecord('guardians', $data['guardian_id'], $tenantId);
        if (!empty($data['branch_id'])) $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        abort_if(!DB::table('student_guardians')->where('tenant_id', $tenantId)->where('student_id', $data['student_id'])->where('guardian_id', $data['guardian_id'])->where('verification_status', 'approved')->exists(), 422, 'The guardian relationship must be approved before safeguarding records can be added.');
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $custody = null;
            if (!empty($data['authority_type'])) {
                $custodyId = $this->insert('guardian_custody_records', ['guardian_id' => $data['guardian_id'], 'student_id' => $data['student_id'], 'tenant_id' => $tenantId, 'authority_type' => $data['authority_type'], 'verification_status' => 'approved', 'evidence_document_id' => null, 'effective_from' => $data['valid_on'] ?? now()->toDateString(), 'effective_until' => null, 'reviewed_by' => $userId]);
                $custody = DB::table('guardian_custody_records')->where('id', $custodyId)->first();
            }
            $restriction = null;
            if (!empty($data['restriction_scope'])) {
                $restrictionId = $this->insert('guardian_access_restrictions', ['guardian_id' => $data['guardian_id'], 'student_id' => $data['student_id'], 'tenant_id' => $tenantId, 'restriction_scope' => $data['restriction_scope'], 'starts_at' => now(), 'ends_at' => null, 'status' => 'active', 'evidence_reference' => $data['evidence_reference'] ?? null, 'reviewed_by' => $userId, 'review_due_on' => null]);
                $restriction = DB::table('guardian_access_restrictions')->where('id', $restrictionId)->first();
            }
            $pickup = null;
            if (!empty($data['pickup_person_name'])) {
                abort_if(empty($data['branch_id']), 422, 'A branch is required for pickup authorization.');
                $pickupId = $this->insert('student_pickup_authorizations', ['student_id' => $data['student_id'], 'guardian_id' => $data['guardian_id'], 'tenant_id' => $tenantId, 'branch_id' => $data['branch_id'], 'pickup_person_name' => $data['pickup_person_name'], 'pickup_person_phone' => $data['pickup_person_phone'] ?? null, 'authorization_type' => $data['authorization_type'] ?? 'guardian', 'valid_on' => $data['valid_on'] ?? null, 'starts_at' => now(), 'ends_at' => null, 'status' => 'approved', 'approved_by' => $userId, 'revoked_at' => null]);
                $pickup = DB::table('student_pickup_authorizations')->where('id', $pickupId)->first();
            }
            return ['custody' => $custody, 'restriction' => $restriction, 'pickup' => $pickup];
        });
        return response()->json(['success' => true, 'message' => 'Guardian safeguarding records saved.', 'data' => $result], 201);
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

    public function generateTranscript(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['student_id' => ['required', 'uuid'], 'transcript_number' => ['required', 'string', 'max:80']]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $resultVersionIds = DB::table('student_academic_results as ar')
                ->join('student_result_versions as rv', 'rv.result_id', '=', 'ar.id')
                ->where('ar.tenant_id', $tenantId)
                ->where('ar.student_id', $data['student_id'])
                ->where('rv.tenant_id', $tenantId)
                ->pluck('rv.id')
                ->map(fn ($id): string => (string) $id)
                ->all();
            $transcript = $this->ensure('academic_transcripts', ['tenant_id' => $tenantId, 'student_id' => $data['student_id'], 'transcript_number' => $data['transcript_number']], ['status' => 'generated']);
            $version = $this->ensure('academic_transcript_versions', ['tenant_id' => $tenantId, 'transcript_id' => $transcript->id, 'version' => 1], ['result_version_ids' => '{}', 'document_path' => null, 'status' => 'generated']);
            if ($resultVersionIds !== []) {
                $arrayLiteral = '{' . implode(',', array_map(static fn (string $id): string => '"' . $id . '"', $resultVersionIds)) . '}';
                DB::statement('UPDATE academic_transcript_versions SET result_version_ids = ?::uuid[] WHERE id = ?', [$arrayLiteral, $version->id]);
            }
            $jobId = $this->insert('academic_document_jobs', ['tenant_id' => $tenantId, 'requested_by' => $userId, 'document_type' => 'transcript', 'filters' => json_encode(['student_id' => $data['student_id'], 'transcript_id' => $transcript->id], JSON_THROW_ON_ERROR), 'status' => 'completed', 'storage_path' => null, 'expires_at' => now()->addDay()]);
            return ['transcript' => DB::table('academic_transcripts')->where('id', $transcript->id)->first(), 'version' => DB::table('academic_transcript_versions')->where('id', $version->id)->first(), 'job' => DB::table('academic_document_jobs')->where('id', $jobId)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Transcript generated from approved result versions.', 'data' => $result], 201);
    }

    public function issueCertificate(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['student_id' => ['required', 'uuid'], 'certificate_code' => ['required', 'string', 'max:80'], 'certificate_name' => ['required', 'string', 'max:160'], 'template_name' => ['required', 'string', 'max:160'], 'award' => ['nullable', 'string', 'max:160']]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $type = $this->ensure('certificate_types', ['tenant_id' => $tenantId, 'code' => $data['certificate_code']], ['name' => $data['certificate_name'], 'status' => 'active']);
            $template = $this->ensure('certificate_templates', ['tenant_id' => $tenantId, 'certificate_type_id' => $type->id, 'name' => $data['template_name']], ['status' => 'active']);
            $templateVersion = $this->ensure('certificate_template_versions', ['tenant_id' => $tenantId, 'template_id' => $template->id, 'version' => 1], ['layout' => json_encode(['award' => $data['award'] ?? null, 'student' => true], JSON_THROW_ON_ERROR), 'status' => 'published']);
            $yearKey = now()->format('Y');
            $sequence = DB::table('certificate_number_sequences')->where('tenant_id', $tenantId)->where('certificate_type_id', $type->id)->where('year_key', $yearKey)->lockForUpdate()->first();
            if (!$sequence) {
                DB::table('certificate_number_sequences')->insert(['tenant_id' => $tenantId, 'certificate_type_id' => $type->id, 'year_key' => $yearKey, 'next_number' => 2]);
                $number = 1;
            } else {
                $number = (int) $sequence->next_number;
                DB::table('certificate_number_sequences')->where('tenant_id', $tenantId)->where('certificate_type_id', $type->id)->where('year_key', $yearKey)->update(['next_number' => $number + 1]);
            }
            $certificateNumber = $data['certificate_code'] . '-' . $yearKey . '-' . str_pad((string) $number, 6, '0', STR_PAD_LEFT);
            $certificateId = $this->insert('certificates', ['tenant_id' => $tenantId, 'student_id' => $data['student_id'], 'certificate_type_id' => $type->id, 'template_version_id' => $templateVersion->id, 'certificate_number' => $certificateNumber, 'document_path' => null, 'status' => 'issued', 'issued_at' => now()]);
            $rawToken = Str::random(48);
            $tokenId = $this->insert('certificate_verification_tokens', ['tenant_id' => $tenantId, 'certificate_id' => $certificateId, 'token_hash' => hash('sha256', $rawToken), 'expires_at' => now()->addYears(5), 'revoked_at' => null]);
            $jobId = $this->insert('academic_document_jobs', ['tenant_id' => $tenantId, 'requested_by' => $userId, 'document_type' => 'certificate', 'filters' => json_encode(['student_id' => $data['student_id'], 'certificate_id' => $certificateId], JSON_THROW_ON_ERROR), 'status' => 'completed', 'storage_path' => null, 'expires_at' => now()->addDay()]);
            return ['certificate' => DB::table('certificates')->where('id', $certificateId)->first(), 'verification_token_id' => $tokenId, 'verification_token' => $rawToken, 'job' => DB::table('academic_document_jobs')->where('id', $jobId)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Certificate issued with a verifiable number.', 'data' => $result], 201);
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

    public function applyDiscount(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'invoice_id' => ['required', 'uuid'],
            'discount_code' => ['required', 'string', 'max:60'],
            'discount_name' => ['required', 'string', 'max:160'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $invoice = DB::table('invoices')->where('tenant_id', $tenantId)->where('id', $data['invoice_id'])->lockForUpdate()->first();
            abort_if(!$invoice, 404, 'Invoice not found.');
            abort_if((float) $data['amount'] > (float) $invoice->balance, 422, 'Discount exceeds the outstanding invoice balance.');
            $account = DB::table('billing_accounts')->where('tenant_id', $tenantId)->where('id', $invoice->billing_account_id)->first();
            abort_if(!$account, 422, 'The invoice billing account is invalid.');
            $type = $this->ensure('discount_types', ['tenant_id' => $tenantId, 'code' => $data['discount_code']], ['name' => $data['discount_name'], 'status' => 'active']);
            $policy = $this->ensure('discount_policies', ['tenant_id' => $tenantId, 'discount_type_id' => $type->id], ['configuration' => json_encode(['reason' => $data['reason'] ?? null], JSON_THROW_ON_ERROR), 'status' => 'active']);
            $existing = DB::table('discount_applications')->where('tenant_id', $tenantId)->where('discount_policy_id', $policy->id)->where('invoice_id', $invoice->id)->where('student_id', $account->student_id)->first();
            if ($existing) return ['application' => $existing, 'policy' => $policy, 'invoice' => $invoice];
            $applicationId = $this->insert('discount_applications', ['tenant_id' => $tenantId, 'discount_policy_id' => $policy->id, 'invoice_id' => $invoice->id, 'student_id' => $account->student_id, 'amount' => $data['amount'], 'currency' => $invoice->currency, 'status' => 'approved']);
            $newDiscount = (float) $invoice->discount_total + (float) $data['amount'];
            $newTotal = max(0, (float) $invoice->subtotal - $newDiscount);
            $newBalance = max(0, (float) $invoice->balance - (float) $data['amount']);
            DB::table('invoices')->where('id', $invoice->id)->update(['discount_total' => $newDiscount, 'total' => $newTotal, 'balance' => $newBalance]);
            if (Schema::hasTable('invoice_status_history')) {
                $this->insert('invoice_status_history', ['tenant_id' => $tenantId, 'invoice_id' => $invoice->id, 'from_status' => $invoice->status, 'to_status' => $invoice->status, 'changed_by' => $userId, 'reason' => 'Discount applied: ' . ($data['reason'] ?? $data['discount_code'])]);
            }
            return ['application' => DB::table('discount_applications')->where('id', $applicationId)->first(), 'policy' => $policy, 'invoice' => DB::table('invoices')->where('id', $invoice->id)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Discount applied and invoice balance recalculated.', 'data' => $result], 201);
    }

    public function awardScholarship(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'program_code' => ['required', 'string', 'max:80'],
            'program_name' => ['required', 'string', 'max:200'],
            'amount' => ['nullable', 'numeric', 'gt:0'],
            'percentage' => ['nullable', 'numeric', 'gt:0', 'lte:100'],
            'currency' => ['nullable', 'string', 'size:3'],
            'invoice_id' => ['nullable', 'uuid'],
        ]);
        abort_if(empty($data['amount']) === empty($data['percentage']), 422, 'Provide exactly one scholarship amount or percentage.');
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $invoice = null;
            if (!empty($data['invoice_id'])) {
                $invoice = DB::table('invoices')->where('tenant_id', $tenantId)->where('id', $data['invoice_id'])->lockForUpdate()->first();
                abort_if(!$invoice, 404, 'Invoice not found.');
                $account = DB::table('billing_accounts')->where('tenant_id', $tenantId)->where('id', $invoice->billing_account_id)->first();
                abort_if(!$account || (string) $account->student_id !== (string) $data['student_id'], 422, 'The invoice does not belong to the selected student.');
            }
            $currency = strtoupper((string) ($data['currency'] ?? $invoice->currency ?? 'MMK'));
            $this->ensureCurrency($currency);
            $program = $this->ensure('scholarship_programs', ['tenant_id' => $tenantId, 'code' => $data['program_code']], ['name' => $data['program_name'], 'configuration' => json_encode([], JSON_THROW_ON_ERROR), 'status' => 'active']);
            $application = $this->ensure('scholarship_applications', ['tenant_id' => $tenantId, 'program_id' => $program->id, 'student_id' => $data['student_id']], ['status' => 'approved', 'submitted_at' => now()]);
            $award = $this->ensure('scholarship_awards', ['tenant_id' => $tenantId, 'application_id' => $application->id], ['student_id' => $data['student_id'], 'amount' => $data['amount'] ?? null, 'percentage' => $data['percentage'] ?? null, 'currency' => $currency, 'status' => 'approved']);
            $allocation = null;
            if ($invoice) {
                $amount = isset($data['amount']) ? (float) $data['amount'] : round((float) $invoice->total * ((float) $data['percentage'] / 100), 4);
                abort_if($amount <= 0 || $amount > (float) $invoice->balance, 422, 'Scholarship allocation exceeds the outstanding invoice balance.');
                $allocation = $this->ensure('scholarship_allocations', ['tenant_id' => $tenantId, 'award_id' => $award->id, 'invoice_id' => $invoice->id], ['amount' => $amount, 'currency' => $invoice->currency]);
                if ((float) $invoice->discount_total + $amount <= (float) $invoice->subtotal) {
                    $newDiscount = (float) $invoice->discount_total + $amount;
                    $newTotal = (float) $invoice->subtotal - $newDiscount;
                    $newBalance = max(0, (float) $invoice->balance - $amount);
                    DB::table('invoices')->where('id', $invoice->id)->update(['discount_total' => $newDiscount, 'total' => $newTotal, 'balance' => $newBalance]);
                    if (Schema::hasTable('invoice_status_history')) $this->insert('invoice_status_history', ['tenant_id' => $tenantId, 'invoice_id' => $invoice->id, 'from_status' => $invoice->status, 'to_status' => $invoice->status, 'changed_by' => $userId, 'reason' => 'Scholarship allocation: ' . $program->code]);
                    $invoice = DB::table('invoices')->where('id', $invoice->id)->first();
                }
            }
            return ['program' => $program, 'application' => $application, 'award' => $award, 'allocation' => $allocation, 'invoice' => $invoice];
        });
        return response()->json(['success' => true, 'message' => 'Scholarship awarded and allocation recorded.', 'data' => $result], 201);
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
        $journal = DB::table('journal_entries')->where('tenant_id', $tenantId)->where('source_type', 'payment')->where('source_id', $payment->id)->first();
        return response()->json(['success' => true, 'message' => 'Payment confirmed and allocated.', 'data' => ['payment' => $payment, 'journal' => $journal]], 201);
    }

    public function requestStudentTransfer(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'from_branch_id' => ['required', 'uuid'],
            'to_branch_id' => ['required', 'uuid', 'different:from_branch_id'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $student = $this->tenantRecord('students', $data['student_id'], $tenantId);
        $this->tenantRecord('branches', $data['from_branch_id'], $tenantId);
        $this->tenantRecord('branches', $data['to_branch_id'], $tenantId);
        abort_if((string) $student->branch_id !== (string) $data['from_branch_id'], 422, 'The source branch does not match the student record.');
        $transfer = DB::transaction(fn (): object => $this->ensure('student_transfers', [
            'tenant_id' => $tenantId,
            'student_id' => $data['student_id'],
            'from_branch_id' => $data['from_branch_id'],
            'to_branch_id' => $data['to_branch_id'],
            'status' => 'pending',
        ], ['reason' => $data['reason'], 'requested_by' => $request->user()->getAuthIdentifier()]));
        return response()->json(['success' => true, 'message' => 'Student transfer requested.', 'data' => ['transfer' => $transfer]], 201);
    }

    public function approveStudentTransfer(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['transfer_id' => ['required', 'uuid'], 'decision' => ['required', Rule::in(['approved', 'rejected'])], 'reason' => ['nullable', 'string', 'max:2000']]);
        $transfer = $this->tenantRecord('student_transfers', $data['transfer_id'], $tenantId);
        abort_if($transfer->status !== 'pending', 422, 'Only pending transfers can be decided.');
        $result = DB::transaction(function () use ($data, $tenantId, $transfer, $request): object {
            $approved = $data['decision'] === 'approved';
            if ($approved) {
                $student = DB::table('students')->where('tenant_id', $tenantId)->where('id', $transfer->student_id)->lockForUpdate()->first();
                abort_if(!$student || (string) $student->branch_id !== (string) $transfer->from_branch_id, 422, 'The student branch changed while the transfer was pending.');
                DB::table('students')->where('tenant_id', $tenantId)->where('id', $transfer->student_id)->update(['branch_id' => $transfer->to_branch_id, 'updated_at' => now()]);
            }
            $updates = ['status' => $approved ? 'completed' : 'rejected', 'approved_by' => $request->user()->getAuthIdentifier(), 'completed_at' => $approved ? now() : null];
            if (!empty($data['reason'])) $updates['reason'] = $data['reason'];
            DB::table('student_transfers')->where('id', $transfer->id)->update($updates);
            return DB::table('student_transfers')->where('id', $transfer->id)->first();
        });
        return response()->json(['success' => true, 'message' => 'Student transfer decision recorded.', 'data' => ['transfer' => $result]], 201);
    }

    public function requestRefund(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['payment_id' => ['required', 'uuid'], 'refund_number' => ['required', 'string', 'max:100'], 'amount' => ['required', 'numeric', 'gt:0'], 'reason' => ['required', 'string', 'max:2000']]);
        $payment = DB::table('payments')->where('tenant_id', $tenantId)->where('id', $data['payment_id'])->where('status', 'confirmed')->first();
        abort_if(!$payment, 404, 'Confirmed payment not found.');
        $alreadyRequested = (float) DB::table('refunds')->where('tenant_id', $tenantId)->where('payment_id', $payment->id)->whereNotIn('status', ['rejected', 'cancelled'])->sum('amount');
        abort_if($alreadyRequested + (float) $data['amount'] > (float) $payment->amount, 422, 'Refunds cannot exceed the confirmed payment amount.');
        $refund = DB::transaction(fn (): object => $this->ensure('refunds', ['tenant_id' => $tenantId, 'refund_number' => $data['refund_number']], ['payment_id' => $payment->id, 'amount' => $data['amount'], 'currency' => $payment->currency, 'reason' => $data['reason'], 'status' => 'requested']));
        return response()->json(['success' => true, 'message' => 'Refund requested.', 'data' => ['refund' => $refund]], 201);
    }

    public function approveRefund(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['refund_id' => ['required', 'uuid'], 'decision' => ['required', Rule::in(['approved', 'rejected'])], 'reason' => ['nullable', 'string', 'max:2000']]);
        $refund = $this->tenantRecord('refunds', $data['refund_id'], $tenantId);
        abort_if($refund->status !== 'requested', 422, 'Only requested refunds can be decided.');
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $refund, $userId): object {
            $approved = $data['decision'] === 'approved';
            $payment = DB::table('payments')->where('tenant_id', $tenantId)->where('id', $refund->payment_id)->lockForUpdate()->first();
            abort_if(!$payment || $payment->status !== 'confirmed', 422, 'The source payment is not refundable.');
            $approvalId = $this->insert('refund_approvals', ['tenant_id' => $tenantId, 'refund_id' => $refund->id, 'approver_id' => $userId, 'decision' => $data['decision'], 'decided_at' => now()]);
            DB::table('refunds')->where('id', $refund->id)->update(['status' => $approved ? 'approved' : 'rejected']);
            $journal = null;
            if ($approved) {
                $allocation = DB::table('payment_allocations')->where('tenant_id', $tenantId)->where('payment_id', $payment->id)->orderBy('created_at')->first();
                if ($allocation) {
                    $invoice = DB::table('invoices')->where('tenant_id', $tenantId)->where('id', $allocation->invoice_id)->lockForUpdate()->first();
                    if ($invoice) {
                        $newBalance = min((float) $invoice->total, (float) $invoice->balance + (float) $refund->amount);
                        DB::table('invoices')->where('id', $invoice->id)->update(['balance' => $newBalance, 'status' => $newBalance >= (float) $invoice->total ? 'issued' : 'partially_paid']);
                    }
                }
                $journal = $this->postRefundJournal($tenantId, $refund->id, (float) $refund->amount, (string) $refund->currency, $userId);
            }
            return (object) ['refund' => DB::table('refunds')->where('id', $refund->id)->first(), 'approval' => DB::table('refund_approvals')->where('id', $approvalId)->first(), 'journal' => $journal];
        });
        return response()->json(['success' => true, 'message' => 'Refund decision recorded.', 'data' => ['refund' => $result->refund, 'approval' => $result->approval, 'journal' => $result->journal]], 201);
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

    public function enrollCourse(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'course_id' => ['required', 'uuid'],
            'student_id' => ['required', 'uuid'],
            'source' => ['sometimes', 'string', 'max:30'],
        ]);
        $course = $this->tenantRecord('lms_courses', $data['course_id'], $tenantId);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        $enrollment = DB::transaction(function () use ($data, $tenantId, $course): object {
            $version = DB::table('lms_course_versions')
                ->where('tenant_id', $tenantId)
                ->where('course_id', $course->id)
                ->whereIn('status', ['published', 'draft'])
                ->orderByDesc('version')
                ->first();
            $enrollment = $this->ensure('lms_course_enrollments', [
                'tenant_id' => $tenantId,
                'course_id' => $course->id,
                'student_id' => $data['student_id'],
            ], [
                'course_version_id' => $version?->id,
                'source' => $data['source'] ?? 'admin',
                'status' => 'active',
                'enrolled_at' => now(),
            ]);
            $requiredLessons = DB::table('lms_lessons')->where('tenant_id', $tenantId)->where('course_id', $course->id)->where('required', true)->count();
            $progress = $this->ensure('lms_course_progress', ['tenant_id' => $tenantId, 'enrollment_id' => $enrollment->id], [
                'completed_lessons' => 0,
                'required_lessons' => $requiredLessons,
                'progress_percent' => 0,
                'status' => $requiredLessons === 0 ? 'completed' : 'in_progress',
                'calculated_at' => now(),
            ]);
            return (object) ['enrollment' => $enrollment, 'progress' => $progress];
        });
        return response()->json(['success' => true, 'message' => 'Student enrolled in course.', 'data' => ['enrollment' => $enrollment->enrollment, 'progress' => $enrollment->progress]], 201);
    }

    public function recordLessonProgress(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'enrollment_id' => ['required', 'uuid'],
            'lesson_id' => ['required', 'uuid'],
            'progress_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'status' => ['sometimes', Rule::in(['not_started', 'in_progress', 'completed'])],
        ]);
        $enrollment = $this->tenantRecord('lms_course_enrollments', $data['enrollment_id'], $tenantId);
        $lesson = $this->tenantRecord('lms_lessons', $data['lesson_id'], $tenantId);
        abort_if((string) $lesson->course_id !== (string) $enrollment->course_id, 422, 'The lesson does not belong to the enrolled course.');
        $progress = DB::transaction(function () use ($data, $tenantId, $enrollment, $lesson): object {
            $lessonVersion = DB::table('lms_lesson_versions')->where('tenant_id', $tenantId)->where('lesson_id', $lesson->id)->orderByDesc('version')->first();
            $percent = (float) $data['progress_percent'];
            $status = $data['status'] ?? ($percent >= 100 ? 'completed' : ($percent > 0 ? 'in_progress' : 'not_started'));
            $lessonProgress = $this->ensure('lms_lesson_progress', ['tenant_id' => $tenantId, 'enrollment_id' => $enrollment->id, 'lesson_id' => $lesson->id], [
                'lesson_version_id' => $lessonVersion?->id,
                'status' => $status,
                'progress_percent' => $percent,
                'completed_at' => $status === 'completed' ? now() : null,
                'last_activity_at' => now(),
            ]);
            DB::table('lms_lesson_progress')->where('id', $lessonProgress->id)->update([
                'lesson_version_id' => $lessonVersion?->id,
                'status' => $status,
                'progress_percent' => $percent,
                'completed_at' => $status === 'completed' ? now() : null,
                'last_activity_at' => now(),
            ]);
            $required = DB::table('lms_lessons')->where('tenant_id', $tenantId)->where('course_id', $enrollment->course_id)->where('required', true)->count();
            $completed = DB::table('lms_lesson_progress as lp')->join('lms_lessons as l', 'l.id', '=', 'lp.lesson_id')->where('lp.tenant_id', $tenantId)->where('lp.enrollment_id', $enrollment->id)->where('l.required', true)->where('lp.status', 'completed')->count();
            $coursePercent = $required > 0 ? round(($completed / $required) * 100, 3) : 100;
            $courseProgress = $this->ensure('lms_course_progress', ['tenant_id' => $tenantId, 'enrollment_id' => $enrollment->id], [
                'completed_lessons' => $completed, 'required_lessons' => $required, 'progress_percent' => $coursePercent, 'status' => $coursePercent >= 100 ? 'completed' : 'in_progress', 'calculated_at' => now(),
            ]);
            DB::table('lms_course_progress')->where('id', $courseProgress->id)->update(['completed_lessons' => $completed, 'required_lessons' => $required, 'progress_percent' => $coursePercent, 'status' => $coursePercent >= 100 ? 'completed' : 'in_progress', 'calculated_at' => now()]);
            if ($coursePercent >= 100) DB::table('lms_course_enrollments')->where('id', $enrollment->id)->update(['status' => 'completed', 'completed_at' => now()]);
            return (object) ['lesson' => DB::table('lms_lesson_progress')->where('id', $lessonProgress->id)->first(), 'course' => DB::table('lms_course_progress')->where('id', $courseProgress->id)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Lesson progress recorded.', 'data' => ['lesson_progress' => $progress->lesson, 'course_progress' => $progress->course]], 201);
    }

    public function createAssignment(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'branch_id' => ['nullable', 'uuid'],
            'course_id' => ['nullable', 'uuid'],
            'subject_id' => ['nullable', 'uuid'],
            'code' => ['required', 'string', 'max:80'],
            'assignment_type' => ['required', 'string', 'max:40'],
            'title' => ['required', 'string', 'max:240'],
            'instructions' => ['required', 'string', 'max:20000'],
            'max_score' => ['nullable', 'numeric', 'min:0'],
            'due_at' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(['draft', 'published', 'archived'])],
            'student_ids' => ['required', 'array', 'min:1'],
            'student_ids.*' => ['uuid'],
        ]);
        if (!empty($data['branch_id'])) $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        if (!empty($data['course_id'])) $this->tenantRecord('lms_courses', $data['course_id'], $tenantId);
        if (!empty($data['subject_id'])) $this->tenantRecord('subjects', $data['subject_id'], $tenantId);
        $studentIds = array_values(array_unique($data['student_ids']));
        $validStudents = DB::table('students')->where('tenant_id', $tenantId)->whereIn('id', $studentIds)->pluck('id')->map(fn ($id): string => (string) $id)->all();
        abort_if(count($validStudents) !== count($studentIds), 422, 'Every assignment recipient must belong to this tenant.');
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId, $studentIds): array {
            $status = $data['status'] ?? 'draft';
            $assignment = $this->ensure('assignments', ['tenant_id' => $tenantId, 'code' => $data['code']], [
                'branch_id' => $data['branch_id'] ?? null, 'category_id' => null, 'course_id' => $data['course_id'] ?? null, 'subject_id' => $data['subject_id'] ?? null, 'assignment_type' => $data['assignment_type'], 'status' => $status,
            ]);
            $version = $this->ensure('assignment_versions', ['tenant_id' => $tenantId, 'assignment_id' => $assignment->id, 'version' => 1], [
                'title_en' => $data['title'], 'title_my' => null, 'instructions' => $data['instructions'], 'max_score' => $data['max_score'] ?? null, 'due_at' => $data['due_at'] ?? null, 'available_from' => now(), 'status' => $status, 'created_by' => $userId,
            ]);
            $recipientIds = [];
            foreach ($studentIds as $studentId) {
                $recipient = $this->ensure('assignment_recipients', ['tenant_id' => $tenantId, 'assignment_id' => $assignment->id, 'student_id' => $studentId], ['assignment_version_id' => $version->id, 'status' => 'assigned']);
                $recipientIds[] = $recipient->id;
            }
            return ['assignment' => $assignment, 'version' => $version, 'recipient_ids' => $recipientIds];
        });
        return response()->json(['success' => true, 'message' => 'Assignment published to students.', 'data' => $result], 201);
    }

    public function submitAssignment(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['assignment_id' => ['required', 'uuid'], 'student_id' => ['required', 'uuid'], 'body' => ['nullable', 'string', 'max:50000'], 'final' => ['sometimes', 'boolean']]);
        $assignment = $this->tenantRecord('assignments', $data['assignment_id'], $tenantId);
        $student = $this->tenantRecord('students', $data['student_id'], $tenantId);
        $version = DB::table('assignment_versions')->where('tenant_id', $tenantId)->where('assignment_id', $assignment->id)->orderByDesc('version')->first();
        abort_if(!$version, 422, 'Assignment has no version.');
        $recipient = DB::table('assignment_recipients')->where('tenant_id', $tenantId)->where('assignment_id', $assignment->id)->where('student_id', $student->id)->first();
        abort_if(!$recipient, 422, 'The student is not an assignment recipient.');
        $submission = DB::transaction(function () use ($data, $tenantId, $assignment, $version, $recipient): object {
            $submission = $this->ensure('assignment_submissions', ['tenant_id' => $tenantId, 'assignment_id' => $assignment->id, 'student_id' => $data['student_id'], 'group_id' => null], ['assignment_version_id' => $version->id, 'recipient_id' => $recipient->id, 'status' => 'draft']);
            $nextVersion = ((int) DB::table('assignment_submission_versions')->where('tenant_id', $tenantId)->where('submission_id', $submission->id)->max('version')) + 1;
            $final = (bool) ($data['final'] ?? false);
            $submissionVersionId = $this->insert('assignment_submission_versions', ['tenant_id' => $tenantId, 'submission_id' => $submission->id, 'version' => $nextVersion, 'body' => $data['body'] ?? null, 'submitted_at' => $final ? now() : null, 'is_final' => $final, 'client_hash' => hash('sha256', (string) ($data['body'] ?? ''))]);
            DB::table('assignment_submissions')->where('id', $submission->id)->update(['status' => $final ? 'submitted' : 'draft', 'final_version' => $final ? $nextVersion : null, 'submitted_at' => $final ? now() : null]);
            return (object) ['submission' => DB::table('assignment_submissions')->where('id', $submission->id)->first(), 'version' => DB::table('assignment_submission_versions')->where('id', $submissionVersionId)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Assignment submission saved.', 'data' => ['submission' => $submission->submission, 'version' => $submission->version]], 201);
    }

    public function evaluateAssignment(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['submission_id' => ['required', 'uuid'], 'score' => ['required', 'numeric', 'min:0'], 'private_notes' => ['nullable', 'string', 'max:10000'], 'publish' => ['sometimes', 'boolean']]);
        $submission = $this->tenantRecord('assignment_submissions', $data['submission_id'], $tenantId);
        $assignmentVersion = DB::table('assignment_versions')->where('tenant_id', $tenantId)->where('assignment_id', $submission->assignment_id)->orderByDesc('version')->first();
        abort_if(!$assignmentVersion, 422, 'Assignment version not found.');
        if ($assignmentVersion->max_score !== null) abort_if((float) $data['score'] > (float) $assignmentVersion->max_score, 422, 'Score cannot exceed the assignment maximum.');
        $evaluatorId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $submission, $evaluatorId): object {
            $evaluation = $this->ensure('assignment_evaluations', ['tenant_id' => $tenantId, 'submission_id' => $submission->id, 'evaluator_id' => $evaluatorId], ['status' => 'evaluated', 'current_version' => 1]);
            $version = $this->ensure('assignment_evaluation_versions', ['tenant_id' => $tenantId, 'evaluation_id' => $evaluation->id, 'version' => 1], ['score' => $data['score'], 'private_notes' => $data['private_notes'] ?? null, 'status' => 'evaluated']);
            DB::table('assignment_evaluations')->where('id', $evaluation->id)->update(['status' => 'evaluated', 'current_version' => 1]);
            if ((bool) ($data['publish'] ?? false)) $this->ensure('assignment_grade_publications', ['tenant_id' => $tenantId, 'evaluation_version_id' => $version->id], ['published_by' => $evaluatorId, 'published_at' => now(), 'status' => 'published']);
            return (object) ['evaluation' => DB::table('assignment_evaluations')->where('id', $evaluation->id)->first(), 'version' => DB::table('assignment_evaluation_versions')->where('id', $version->id)->first(), 'publication' => DB::table('assignment_grade_publications')->where('tenant_id', $tenantId)->where('evaluation_version_id', $version->id)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Assignment evaluated.', 'data' => ['evaluation' => $result->evaluation, 'version' => $result->version, 'publication' => $result->publication]], 201);
    }

    public function createQuiz(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'course_id' => ['required', 'uuid'],
            'subject_id' => ['required', 'uuid'],
            'code' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:240'],
            'question_type' => ['sometimes', 'string', 'max:40'],
            'question_text' => ['required', 'string', 'max:10000'],
            'answer' => ['required', 'string', 'max:2000'],
            'points' => ['required', 'numeric', 'gt:0'],
            'status' => ['sometimes', Rule::in(['draft', 'published', 'archived'])],
        ]);
        $this->tenantRecord('lms_courses', $data['course_id'], $tenantId);
        $this->tenantRecord('subjects', $data['subject_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $status = $data['status'] ?? 'published';
            $bank = $this->ensure('question_banks', ['tenant_id' => $tenantId, 'code' => 'LMS-' . $data['code']], ['name' => $data['title'] . ' question bank', 'subject_id' => $data['subject_id'], 'scope_type' => 'course', 'status' => 'active']);
            $questionId = $this->insert('questions', ['tenant_id' => $tenantId, 'bank_id' => $bank->id, 'subject_id' => $data['subject_id'], 'question_type' => $data['question_type'] ?? 'short_answer', 'difficulty' => 'standard', 'status' => 'published', 'created_by' => $userId]);
            $questionVersionId = $this->insert('question_versions', ['tenant_id' => $tenantId, 'question_id' => $questionId, 'version' => 1, 'content' => json_encode(['text' => $data['question_text']], JSON_THROW_ON_ERROR), 'max_marks' => $data['points'], 'review_status' => 'approved', 'approved_by' => $userId, 'published_at' => now()]);
            $answerKeyId = $this->insert('question_answer_keys', ['question_version_id' => $questionVersionId, 'answer_configuration' => json_encode(['accepted' => [$data['answer']]], JSON_THROW_ON_ERROR), 'marking_configuration' => json_encode(['case_sensitive' => false], JSON_THROW_ON_ERROR), 'status' => 'published']);
            $quiz = $this->ensure('quizzes', ['tenant_id' => $tenantId, 'code' => $data['code']], ['assignment_id' => null, 'course_id' => $data['course_id'], 'title_en' => $data['title'], 'title_my' => null, 'status' => $status]);
            $version = $this->ensure('quiz_versions', ['tenant_id' => $tenantId, 'quiz_id' => $quiz->id, 'version' => 1], ['configuration' => json_encode(['max_attempts' => 1], JSON_THROW_ON_ERROR), 'status' => $status]);
            $section = $this->ensure('quiz_sections', ['tenant_id' => $tenantId, 'quiz_version_id' => $version->id, 'display_order' => 1], ['name' => 'Default section']);
            $item = $this->ensure('quiz_question_items', ['tenant_id' => $tenantId, 'section_id' => $section->id, 'display_order' => 1], ['question_version_id' => $questionVersionId, 'points' => $data['points']]);
            return ['quiz' => $quiz, 'version' => $version, 'section' => $section, 'item' => $item, 'question_version_id' => $questionVersionId, 'answer_key_id' => $answerKeyId];
        });
        return response()->json(['success' => true, 'message' => 'Quiz published with a question item.', 'data' => $result], 201);
    }

    public function startQuizAttempt(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['quiz_id' => ['required', 'uuid'], 'student_id' => ['required', 'uuid'], 'enrollment_id' => ['required', 'uuid']]);
        $quiz = $this->tenantRecord('quizzes', $data['quiz_id'], $tenantId);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        $enrollment = $this->tenantRecord('lms_course_enrollments', $data['enrollment_id'], $tenantId);
        abort_if((string) $enrollment->student_id !== (string) $data['student_id'] || (string) $enrollment->course_id !== (string) $quiz->course_id, 422, 'The LMS enrollment does not match the quiz student and course.');
        $version = DB::table('quiz_versions')->where('tenant_id', $tenantId)->where('quiz_id', $quiz->id)->orderByDesc('version')->first();
        abort_if(!$version, 422, 'Quiz has no published version.');
        $result = DB::transaction(function () use ($data, $tenantId, $quiz, $version): array {
            $attemptNumber = ((int) DB::table('quiz_attempts')->where('tenant_id', $tenantId)->where('quiz_id', $quiz->id)->where('student_id', $data['student_id'])->max('attempt_number')) + 1;
            $attemptId = $this->insert('quiz_attempts', ['tenant_id' => $tenantId, 'quiz_id' => $quiz->id, 'quiz_version_id' => $version->id, 'student_id' => $data['student_id'], 'attempt_number' => $attemptNumber, 'status' => 'started', 'started_at' => now(), 'expires_at' => null]);
            $items = [];
            foreach (DB::table('quiz_question_items as qi')->join('quiz_sections as qs', 'qs.id', '=', 'qi.section_id')->where('qi.tenant_id', $tenantId)->where('qs.quiz_version_id', $version->id)->orderBy('qi.display_order')->get(['qi.question_version_id', 'qi.display_order', 'qi.points']) as $item) {
                $itemId = $this->insert('quiz_attempt_items', ['tenant_id' => $tenantId, 'attempt_id' => $attemptId, 'question_version_id' => $item->question_version_id, 'display_order' => $item->display_order, 'points' => $item->points]);
                $items[] = DB::table('quiz_attempt_items')->where('id', $itemId)->first();
            }
            abort_if(count($items) === 0, 422, 'Quiz has no question items.');
            return ['attempt' => DB::table('quiz_attempts')->where('id', $attemptId)->first(), 'items' => $items];
        });
        return response()->json(['success' => true, 'message' => 'Quiz attempt started.', 'data' => $result], 201);
    }

    public function submitQuizAttempt(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['attempt_id' => ['required', 'uuid'], 'answer' => ['required', 'string', 'max:5000']]);
        $attempt = $this->tenantRecord('quiz_attempts', $data['attempt_id'], $tenantId);
        abort_if($attempt->status !== 'started', 422, 'The quiz attempt is no longer open.');
        $result = DB::transaction(function () use ($data, $tenantId, $attempt): array {
            $item = DB::table('quiz_attempt_items')->where('tenant_id', $tenantId)->where('attempt_id', $attempt->id)->orderBy('display_order')->first();
            abort_if(!$item, 422, 'Quiz attempt has no question items.');
            $answer = $this->ensure('quiz_answers', ['tenant_id' => $tenantId, 'attempt_item_id' => $item->id], ['answer_payload' => json_encode(['answer' => $data['answer']], JSON_THROW_ON_ERROR), 'submitted_at' => now()]);
            DB::table('quiz_answers')->where('id', $answer->id)->update(['answer_payload' => json_encode(['answer' => $data['answer']], JSON_THROW_ON_ERROR), 'submitted_at' => now()]);
            $revision = $this->ensure('quiz_answer_revisions', ['tenant_id' => $tenantId, 'answer_id' => $answer->id, 'revision' => 1], ['answer_payload' => json_encode(['answer' => $data['answer']], JSON_THROW_ON_ERROR), 'created_at' => now()]);
            $submission = $this->ensure('quiz_submissions', ['tenant_id' => $tenantId, 'attempt_id' => $attempt->id], ['submitted_at' => now(), 'status' => 'submitted']);
            DB::table('quiz_attempts')->where('id', $attempt->id)->update(['status' => 'submitted', 'submitted_at' => now()]);
            return ['submission' => $submission, 'answer' => DB::table('quiz_answers')->where('id', $answer->id)->first(), 'revision' => $revision];
        });
        return response()->json(['success' => true, 'message' => 'Quiz attempt submitted.', 'data' => $result], 201);
    }

    public function evaluateQuizSubmission(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['submission_id' => ['required', 'uuid'], 'score' => ['nullable', 'numeric', 'min:0']]);
        $submission = $this->tenantRecord('quiz_submissions', $data['submission_id'], $tenantId);
        $attempt = $this->tenantRecord('quiz_attempts', $submission->attempt_id, $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $submission, $attempt, $userId): array {
            $item = DB::table('quiz_attempt_items')->where('tenant_id', $tenantId)->where('attempt_id', $attempt->id)->orderBy('display_order')->first();
            $answer = DB::table('quiz_answers')->where('tenant_id', $tenantId)->where('attempt_item_id', $item->id)->first();
            $key = DB::table('question_answer_keys')->where('question_version_id', $item->question_version_id)->orderByDesc('id')->first();
            $payload = json_decode((string) ($answer->answer_payload ?? '{}'), true) ?: [];
            $keyPayload = json_decode((string) ($key->answer_configuration ?? '{}'), true) ?: [];
            $accepted = array_map('strtolower', array_map('strval', $keyPayload['accepted'] ?? []));
            $calculatedScore = in_array(strtolower((string) ($payload['answer'] ?? '')), $accepted, true) ? (float) $item->points : 0.0;
            $score = array_key_exists('score', $data) && $data['score'] !== null ? (float) $data['score'] : $calculatedScore;
            abort_if($score > (float) $item->points, 422, 'Quiz score cannot exceed question points.');
            $marking = $this->ensure('quiz_markings', ['tenant_id' => $tenantId, 'submission_id' => $submission->id, 'item_id' => $item->id], ['score' => $score, 'marker_id' => $userId, 'status' => 'marked']);
            $evaluation = $this->ensure('quiz_evaluations', ['tenant_id' => $tenantId, 'submission_id' => $submission->id], ['evaluator_id' => $userId, 'score' => $score, 'status' => 'evaluated']);
            DB::table('quiz_evaluations')->where('id', $evaluation->id)->update(['evaluator_id' => $userId, 'score' => $score, 'status' => 'evaluated']);
            $resultVersion = $this->ensure('quiz_result_versions', ['tenant_id' => $tenantId, 'submission_id' => $submission->id, 'version' => 1], ['score' => $score, 'percentage' => $item->points > 0 ? ($score / (float) $item->points) * 100 : 0, 'status' => 'calculated']);
            return ['marking' => $marking, 'evaluation' => $evaluation, 'result' => $resultVersion];
        });
        return response()->json(['success' => true, 'message' => 'Quiz submission evaluated.', 'data' => $result], 201);
    }

    public function publishQuizResult(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['result_version_id' => ['required', 'uuid']]);
        $result = $this->tenantRecord('quiz_result_versions', $data['result_version_id'], $tenantId);
        $publication = $this->ensure('quiz_feedback_publications', ['tenant_id' => $tenantId, 'result_version_id' => $result->id], ['published_by' => $request->user()->getAuthIdentifier(), 'published_at' => now()]);
        DB::table('quiz_result_versions')->where('id', $result->id)->update(['status' => 'published']);
        return response()->json(['success' => true, 'message' => 'Quiz result published.', 'data' => ['result' => DB::table('quiz_result_versions')->where('id', $result->id)->first(), 'publication' => $publication]], 201);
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
                $values = ['tenant_id' => $tenant->id, 'branch_id' => $data['branch_id'], 'intake_id' => $data['intake_id'], 'application_reference' => $applicationNumber, 'status' => 'submitted', 'submitted_at' => now(), 'applicant_email' => $data['email'], 'requested_level' => $data['requested_level'] ?? null, 'source' => 'online'];
                if (Schema::hasColumn('admission_applications', 'applicant_name')) $values['applicant_name'] = $data['name'];
                $id = $this->insert('admission_applications', $values);
            }
            return DB::table('admission_applications')->where('id', $id)->first();
        });
        return response()->json(['success' => true, 'message' => 'Online admission submitted.', 'data' => ['application' => $application]], 201);
    }

    public function reviewAdmission(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['application_id' => ['required', 'uuid'], 'outcome' => ['required', Rule::in(['under_review', 'approved', 'rejected', 'needs_information'])], 'internal_notes' => ['nullable', 'string', 'max:10000']]);
        $application = $this->tenantRecord('admission_applications', $data['application_id'], $tenantId);
        $reviewerId = (string) $request->user()->getAuthIdentifier();
        $review = DB::transaction(function () use ($data, $application, $tenantId, $reviewerId): object {
            if (Schema::hasColumn('admission_reviews', 'outcome')) {
                $reviewId = $this->insert('admission_reviews', ['application_id' => $application->id, 'tenant_id' => $tenantId, 'reviewer_id' => $reviewerId, 'outcome' => $data['outcome'], 'checklist' => json_encode([], JSON_THROW_ON_ERROR), 'internal_notes' => $data['internal_notes'] ?? null]);
            } else {
                $reviewId = $this->insert('admission_reviews', ['application_id' => $application->id, 'tenant_id' => $tenantId, 'reviewer_id' => $reviewerId, 'comments' => $data['internal_notes'] ?? null, 'status' => $data['outcome']]);
            }
            $status = $data['outcome'] === 'under_review' || $data['outcome'] === 'needs_information' ? $data['outcome'] : $data['outcome'];
            DB::table('admission_applications')->where('id', $application->id)->where('tenant_id', $tenantId)->update(['status' => $status, 'updated_at' => now()]);
            return DB::table('admission_reviews')->where('id', $reviewId)->first();
        });
        return response()->json(['success' => true, 'message' => 'Admission review recorded.', 'data' => ['review' => $review]], 201);
    }

    public function approveAdmission(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['application_id' => ['required', 'uuid'], 'decision' => ['required', Rule::in(['admitted', 'rejected', 'waitlisted'])], 'reason' => ['nullable', 'string', 'max:5000']]);
        $application = $this->tenantRecord('admission_applications', $data['application_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $decision = DB::transaction(function () use ($data, $application, $tenantId, $userId): ?object {
            $record = null;
            if (Schema::hasTable('admission_decisions')) {
                $record = $this->ensure('admission_decisions', ['tenant_id' => $tenantId, 'application_id' => $application->id], ['decision' => $data['decision'], 'decided_by' => $userId, 'reason' => $data['reason'] ?? null, 'decided_at' => now()]);
            }
            DB::table('admission_applications')->where('id', $application->id)->where('tenant_id', $tenantId)->update(['status' => $data['decision'], 'updated_at' => now()]);
            return $record;
        });
        return response()->json(['success' => true, 'message' => 'Admission decision recorded.', 'data' => ['decision' => $decision, 'application_id' => $application->id]], 201);
    }

    public function convertAdmission(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['application_id' => ['required', 'uuid'], 'student_identifier' => ['nullable', 'string', 'max:40'], 'academic_year_id' => ['nullable', 'uuid']]);
        $application = $this->tenantRecord('admission_applications', $data['application_id'], $tenantId);
        abort_unless(in_array($application->status, ['admitted', 'approved'], true), 422, 'Only an approved admission can be converted.');
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $application, $tenantId, $userId): array {
            $existing = Schema::hasTable('admission_student_conversions') ? DB::table('admission_student_conversions')->where('tenant_id', $tenantId)->where('application_id', $application->id)->first() : null;
            if ($existing) return ['student' => DB::table('students')->where('tenant_id', $tenantId)->where('id', $existing->student_id)->first(), 'conversion' => $existing];
            $branchId = $application->branch_id ?? ($data['branch_id'] ?? null);
            abort_if(!$branchId, 422, 'The admission has no branch assignment.');
            $this->tenantRecord('branches', $branchId, $tenantId);
            $identifier = $data['student_identifier'] ?? 'ADM-' . strtoupper(substr(str_replace('-', '', (string) $application->id), 0, 10));
            $name = (string) ($application->applicant_name ?? 'Applicant ' . ($application->applicant_email ?? ''));
            $studentValues = ['tenant_id' => $tenantId, 'branch_id' => $branchId, 'student_identifier' => $identifier, 'status' => 'active', 'full_name' => $name, 'admission_date' => now()->toDateString()];
            if (Schema::hasColumn('students', 'source_application_id')) $studentValues['source_application_id'] = $application->id;
            $studentId = $this->insert('students', $studentValues);
            $enrollment = null;
            if ($data['academic_year_id'] ?? null) {
                $this->tenantRecord('academic_years', $data['academic_year_id'], $tenantId);
                $enrollmentId = $this->insert('student_enrollments', ['student_id' => $studentId, 'tenant_id' => $tenantId, 'branch_id' => $branchId, 'academic_year_id' => $data['academic_year_id'], 'status' => 'active']);
                $enrollment = DB::table('student_enrollments')->where('id', $enrollmentId)->first();
            }
            $conversion = null;
            if (Schema::hasTable('admission_student_conversions')) $conversion = $this->ensure('admission_student_conversions', ['tenant_id' => $tenantId, 'application_id' => $application->id], ['student_id' => $studentId, 'converted_by' => $userId, 'converted_at' => now()]);
            DB::table('admission_applications')->where('id', $application->id)->where('tenant_id', $tenantId)->update(['status' => 'converted', 'updated_at' => now()]);
            return ['student' => DB::table('students')->where('id', $studentId)->first(), 'enrollment' => $enrollment, 'conversion' => $conversion];
        });
        return response()->json(['success' => true, 'message' => 'Admission converted to a student.', 'data' => $result], 201);
    }

    public function markEmployeeAttendance(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'employee_id' => ['required', 'uuid'],
            'branch_id' => ['required', 'uuid'],
            'service_date' => ['required', 'date'],
            'status' => ['required', Rule::in(['present', 'absent', 'late', 'leave', 'unmarked'])],
            'recorded_minutes' => ['nullable', 'integer', 'min:0'],
            'late_minutes' => ['nullable', 'integer', 'min:0'],
        ]);
        $this->tenantRecord('employees', $data['employee_id'], $tenantId);
        $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $record = DB::transaction(fn (): object => $this->ensure('employee_attendance_records', ['tenant_id' => $tenantId, 'employee_id' => $data['employee_id'], 'service_date' => $data['service_date']], [
            'branch_id' => $data['branch_id'], 'status' => $data['status'], 'recorded_minutes' => $data['recorded_minutes'] ?? null, 'late_minutes' => $data['late_minutes'] ?? null, 'approval_status' => 'draft',
        ]));
        return response()->json(['success' => true, 'message' => 'Employee attendance recorded.', 'data' => ['record' => $record]], 201);
    }

    public function requestLeave(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'employee_id' => ['required', 'uuid'],
            'leave_type_id' => ['nullable', 'uuid'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:5000'],
        ]);
        $this->tenantRecord('employees', $data['employee_id'], $tenantId);
        $leaveTypeId = $data['leave_type_id'] ?? null;
        if ($leaveTypeId) $this->tenantRecord('leave_types', $leaveTypeId, $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $requestRecord = DB::transaction(function () use ($data, $tenantId, $leaveTypeId, $userId): object {
            $type = $leaveTypeId ? DB::table('leave_types')->where('id', $leaveTypeId)->first() : $this->ensure('leave_types', ['tenant_id' => $tenantId, 'code' => 'GENERAL'], ['name' => 'General leave', 'category' => 'general', 'paid' => false, 'requires_document' => false, 'status' => 'active']);
            return $this->ensure('leave_requests', ['tenant_id' => $tenantId, 'employee_id' => $data['employee_id'], 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on']], [
                'leave_type_id' => $type->id, 'reason' => $data['reason'] ?? null, 'status' => 'submitted', 'requested_by' => $userId,
            ]);
        });
        return response()->json(['success' => true, 'message' => 'Leave request submitted.', 'data' => ['request' => $requestRecord]], 201);
    }

    public function assignSalaryStructure(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'employee_id' => ['required', 'uuid'],
            'structure_code' => ['required', 'string', 'max:80'],
            'structure_name' => ['required', 'string', 'max:180'],
            'component_code' => ['required', 'string', 'max:80'],
            'component_name' => ['required', 'string', 'max:160'],
            'component_type' => ['required', Rule::in(['earning', 'deduction', 'employer_cost'])],
            'amount' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'effective_from' => ['required', 'date'],
            'benefit_name' => ['nullable', 'string', 'max:160'],
            'benefit_amount' => ['nullable', 'numeric', 'min:0'],
        ]);
        $this->tenantRecord('employees', $data['employee_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $currency = strtoupper($data['currency']);
            $this->ensureCurrency($currency);
            $component = $this->ensure('salary_components', ['tenant_id' => $tenantId, 'code' => $data['component_code']], ['name' => $data['component_name'], 'component_type' => $data['component_type'], 'taxable' => $data['component_type'] === 'earning', 'status' => 'active']);
            $structure = $this->ensure('salary_structures', ['tenant_id' => $tenantId, 'code' => $data['structure_code']], ['name' => $data['structure_name'], 'currency' => $currency, 'status' => 'active']);
            $version = $this->ensure('salary_structure_versions', ['tenant_id' => $tenantId, 'structure_id' => $structure->id, 'version' => 1], ['effective_from' => $data['effective_from'], 'effective_until' => null, 'status' => 'active']);
            $item = $this->ensure('salary_structure_items', ['tenant_id' => $tenantId, 'structure_version_id' => $version->id, 'component_id' => $component->id], ['amount' => $data['amount'], 'rate' => null, 'calculation_rule' => json_encode(['source' => 'workflow'], JSON_THROW_ON_ERROR)]);
            $assignment = $this->ensure('employee_salary_assignments', ['tenant_id' => $tenantId, 'employee_id' => $data['employee_id'], 'effective_from' => $data['effective_from']], ['contract_id' => null, 'structure_version_id' => $version->id, 'effective_until' => null, 'status' => 'active']);
            $benefit = null;
            if (!empty($data['benefit_name'])) $benefit = $this->insert('employee_benefits', ['tenant_id' => $tenantId, 'employee_id' => $data['employee_id'], 'component_id' => $component->id, 'name' => $data['benefit_name'], 'amount' => $data['benefit_amount'] ?? 0, 'currency' => $currency, 'effective_from' => $data['effective_from'], 'effective_until' => null]);
            return ['component' => $component, 'structure' => $structure, 'version' => $version, 'item' => $item, 'assignment' => $assignment, 'benefit' => $benefit ? DB::table('employee_benefits')->where('id', $benefit)->first() : null];
        });
        return response()->json(['success' => true, 'message' => 'Employee salary structure assigned.', 'data' => $result], 201);
    }

    public function configurePayrollTax(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:160'],
            'effective_from' => ['required', 'date'],
            'lower_bound' => ['required', 'numeric', 'min:0'],
            'upper_bound' => ['nullable', 'numeric', 'gte:lower_bound'],
            'rate' => ['required', 'numeric', 'min:0', 'max:1'],
            'gross_amount' => ['nullable', 'numeric', 'min:0'],
        ]);
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $policy = $this->ensure('payroll_tax_policies', ['tenant_id' => $tenantId, 'code' => $data['code']], ['name' => $data['name'], 'status' => 'active', 'effective_from' => $data['effective_from']]);
            $bracket = $this->ensure('payroll_tax_brackets', ['tenant_id' => $tenantId, 'policy_id' => $policy->id, 'lower_bound' => $data['lower_bound']], ['upper_bound' => $data['upper_bound'] ?? null, 'rate' => $data['rate']]);
            $taxable = null;
            $tax = null;
            if (array_key_exists('gross_amount', $data) && $data['gross_amount'] !== null) {
                $gross = (float) $data['gross_amount'];
                $upper = $data['upper_bound'] ?? null;
                $taxable = max(0, ($upper === null ? $gross : min($gross, (float) $upper)) - (float) $data['lower_bound']);
                $tax = round($taxable * (float) $data['rate'], 4);
            }
            return ['policy' => $policy, 'bracket' => $bracket, 'taxable_amount' => $taxable, 'calculated_tax' => $tax];
        });
        return response()->json(['success' => true, 'message' => 'Payroll tax policy configured.', 'data' => $result], 201);
    }

    public function recordClinicVisit(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'branch_id' => ['nullable', 'uuid'],
            'clinic_id' => ['nullable', 'uuid'],
            'incident_type' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:10000'],
        ]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        if (!empty($data['branch_id'])) $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $clinic = !empty($data['clinic_id']) ? $this->tenantRecord('school_clinics', $data['clinic_id'], $tenantId) : $this->ensure('school_clinics', ['tenant_id' => $tenantId, 'code' => 'MAIN'], ['branch_id' => $data['branch_id'] ?? null, 'name' => 'Main school clinic', 'status' => 'active']);
            $visitId = $this->insert('clinic_visits', ['tenant_id' => $tenantId, 'clinic_id' => $clinic->id, 'student_id' => $data['student_id'], 'attended_by' => $userId, 'status' => 'open']);
            $incident = null;
            if (!empty($data['incident_type']) && !empty($data['description'])) {
                $incidentId = $this->insert('student_health_incidents', ['tenant_id' => $tenantId, 'student_id' => $data['student_id'], 'visit_id' => $visitId, 'incident_type' => $data['incident_type'], 'description' => $data['description'], 'reported_by' => $userId, 'status' => 'open']);
                $incident = DB::table('student_health_incidents')->where('id', $incidentId)->first();
            }
            return ['visit' => DB::table('clinic_visits')->where('id', $visitId)->first(), 'incident' => $incident];
        });
        return response()->json(['success' => true, 'message' => 'Clinic visit recorded.', 'data' => $result], 201);
    }

    public function updateHealthProfile(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'blood_group' => ['nullable', 'string', 'max:20'],
            'emergency_notes' => ['nullable', 'string', 'max:10000'],
            'consent_status' => ['sometimes', Rule::in(['pending', 'granted', 'revoked'])],
            'allergen' => ['nullable', 'string', 'max:160'],
            'allergy_severity' => ['nullable', 'string', 'max:30'],
            'allergy_reaction' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $profile = $this->ensure('student_health_profiles', ['tenant_id' => $tenantId, 'student_id' => $data['student_id']], [
                'blood_group' => $data['blood_group'] ?? null,
                'emergency_notes' => $data['emergency_notes'] ?? null,
                'consent_status' => $data['consent_status'] ?? 'pending',
            ]);
            DB::table('student_health_profiles')->where('id', $profile->id)->update([
                'blood_group' => $data['blood_group'] ?? $profile->blood_group,
                'emergency_notes' => $data['emergency_notes'] ?? $profile->emergency_notes,
                'consent_status' => $data['consent_status'] ?? $profile->consent_status,
            ]);
            $allergy = null;
            if (!empty($data['allergen'])) {
                $allergyId = $this->insert('student_allergies', [
                    'tenant_id' => $tenantId,
                    'health_profile_id' => $profile->id,
                    'allergen' => $data['allergen'],
                    'severity' => $data['allergy_severity'] ?? null,
                    'reaction' => $data['allergy_reaction'] ?? null,
                    'verified_by' => $userId,
                    'status' => 'active',
                ]);
                $allergy = DB::table('student_allergies')->where('id', $allergyId)->first();
            }
            $accessEventId = $this->insert('health_access_events', [
                'tenant_id' => $tenantId,
                'student_id' => $data['student_id'],
                'actor_id' => $userId,
                'purpose' => 'Health profile maintenance',
                'accessed_at' => now(),
            ]);
            return [
                'profile' => DB::table('student_health_profiles')->where('id', $profile->id)->first(),
                'allergy' => $allergy,
                'access_event' => DB::table('health_access_events')->where('id', $accessEventId)->first(),
            ];
        });
        return response()->json(['success' => true, 'message' => 'Student health profile saved.', 'data' => $result], 201);
    }

    public function authorizeMedication(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'medication_name' => ['required', 'string', 'max:160'],
            'instructions' => ['required', 'string', 'max:5000'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
        ]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        $authorizationId = $this->insert('student_medication_authorizations', [
            'tenant_id' => $tenantId,
            'student_id' => $data['student_id'],
            'medication_name' => $data['medication_name'],
            'instructions' => $data['instructions'],
            'authorized_by' => $request->user()->getAuthIdentifier(),
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'] ?? null,
            'status' => 'active',
        ]);
        return response()->json(['success' => true, 'message' => 'Medication authorization saved.', 'data' => ['authorization' => DB::table('student_medication_authorizations')->where('id', $authorizationId)->first()]], 201);
    }

    public function administerMedication(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'authorization_id' => ['required', 'uuid'],
            'administered_at' => ['required', 'date'],
            'outcome' => ['required', Rule::in(['given', 'refused', 'missed', 'held'])],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        $authorization = $this->tenantRecord('student_medication_authorizations', $data['authorization_id'], $tenantId);
        abort_if($authorization->status !== 'active', 422, 'The medication authorization is not active.');
        $recordId = $this->insert('medication_administration_records', [
            'tenant_id' => $tenantId,
            'authorization_id' => $authorization->id,
            'administered_by' => $request->user()->getAuthIdentifier(),
            'administered_at' => $data['administered_at'],
            'outcome' => $data['outcome'],
            'notes' => $data['notes'] ?? null,
        ]);
        return response()->json(['success' => true, 'message' => 'Medication administration recorded.', 'data' => ['record' => DB::table('medication_administration_records')->where('id', $recordId)->first()]], 201);
    }

    public function createTimetable(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'branch_id' => ['required', 'uuid'],
            'academic_year_id' => ['required', 'uuid'],
            'academic_period_id' => ['nullable', 'uuid'],
            'section_id' => ['required', 'uuid'],
            'class_subject_id' => ['required', 'uuid'],
            'teacher_employee_id' => ['required', 'uuid'],
            'name' => ['required', 'string', 'max:160'],
            'bell_schedule_code' => ['sometimes', 'string', 'max:60'],
            'period_code' => ['required', 'string', 'max:40'],
            'period_name' => ['required', 'string', 'max:120'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'weekday' => ['required', 'integer', 'between:1,7'],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);
        $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $this->tenantRecord('academic_years', $data['academic_year_id'], $tenantId);
        $this->tenantRecord('class_sections', $data['section_id'], $tenantId);
        $this->tenantRecord('class_subjects', $data['class_subject_id'], $tenantId);
        $this->tenantRecord('employees', $data['teacher_employee_id'], $tenantId);
        if (!empty($data['academic_period_id'])) $this->tenantRecord('academic_periods', $data['academic_period_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $bellSchedule = $this->ensure('bell_schedules', ['tenant_id' => $tenantId, 'code' => $data['bell_schedule_code'] ?? 'MAIN'], [
                'branch_id' => $data['branch_id'],
                'name' => 'Main bell schedule',
                'timezone' => config('app.timezone', 'Asia/Yangon'),
                'effective_from' => $data['effective_from'],
                'effective_until' => $data['effective_until'] ?? null,
                'status' => 'active',
            ]);
            $bellVersion = $this->ensure('bell_schedule_versions', ['tenant_id' => $tenantId, 'schedule_id' => $bellSchedule->id, 'version' => 1], [
                'status' => 'published',
                'effective_from' => $data['effective_from'],
                'effective_until' => $data['effective_until'] ?? null,
                'approved_by' => $userId,
                'published_at' => now(),
            ]);
            $this->ensure('bell_schedule_days', ['tenant_id' => $tenantId, 'schedule_version_id' => $bellVersion->id, 'weekday' => $data['weekday']], [
                'label' => 'Instructional day',
                'is_instructional' => true,
            ]);
            $timetable = $this->ensure('timetables', ['tenant_id' => $tenantId, 'branch_id' => $data['branch_id'], 'academic_year_id' => $data['academic_year_id'], 'name' => $data['name']], [
                'academic_period_id' => $data['academic_period_id'] ?? null,
                'cycle_id' => null,
                'status' => 'draft',
                'created_by' => $userId,
            ]);
            $version = $this->ensure('timetable_versions', ['tenant_id' => $tenantId, 'timetable_id' => $timetable->id, 'version' => 1], [
                'status' => 'draft',
                'input_snapshot' => json_encode($data, JSON_THROW_ON_ERROR),
                'constraint_version' => 'baseline-v1',
                'score' => 100,
            ]);
            $period = $this->ensure('timetable_periods', ['tenant_id' => $tenantId, 'schedule_version_id' => $bellVersion->id, 'code' => $data['period_code']], [
                'name' => $data['period_name'],
                'category' => 'teaching',
                'starts_at' => $data['starts_at'],
                'ends_at' => $data['ends_at'],
                'display_order' => 1,
            ]);
            $entry = $this->ensure('timetable_entries', ['tenant_id' => $tenantId, 'timetable_version_id' => $version->id, 'weekday' => $data['weekday'], 'period_id' => $period->id, 'section_id' => $data['section_id'], 'class_subject_id' => $data['class_subject_id'], 'teacher_employee_id' => $data['teacher_employee_id']], [
                'week_number' => null,
                'group_id' => null,
                'room_id' => null,
                'fixed' => false,
                'starts_on' => $data['effective_from'],
                'ends_on' => $data['effective_until'] ?? null,
                'status' => 'draft',
            ]);
            return ['timetable' => $timetable, 'version' => $version, 'bell_schedule' => $bellSchedule, 'period' => $period, 'entry' => $entry];
        });
        return response()->json(['success' => true, 'message' => 'Timetable draft created.', 'data' => $result], 201);
    }

    public function publishTimetable(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'timetable_version_id' => ['required', 'uuid'],
            'effective_from' => ['required', 'date'],
            'effective_until' => ['nullable', 'date', 'after_or_equal:effective_from'],
        ]);
        $version = $this->tenantRecord('timetable_versions', $data['timetable_version_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $version, $userId): array {
            $approval = $this->ensure('timetable_approvals', ['tenant_id' => $tenantId, 'timetable_version_id' => $version->id, 'approver_id' => $userId], [
                'decision' => 'approved',
                'reason' => 'Published by authorized administrator',
            ]);
            DB::table('timetable_versions')->where('id', $version->id)->update(['status' => 'published', 'approved_by' => $userId, 'published_at' => now()]);
            DB::table('timetables')->where('id', $version->timetable_id)->where('tenant_id', $tenantId)->update(['status' => 'published']);
            $publication = $this->ensure('timetable_publications', ['tenant_id' => $tenantId, 'timetable_version_id' => $version->id, 'effective_from' => $data['effective_from']], [
                'published_by' => $userId,
                'effective_until' => $data['effective_until'] ?? null,
                'published_at' => now(),
            ]);
            return ['approval' => $approval, 'publication' => $publication, 'version' => DB::table('timetable_versions')->where('id', $version->id)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Timetable published.', 'data' => $result], 201);
    }

    public function scheduleLessonOccurrence(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['timetable_entry_id' => ['required', 'uuid'], 'service_date' => ['required', 'date']]);
        $entry = $this->tenantRecord('timetable_entries', $data['timetable_entry_id'], $tenantId);
        $period = $this->tenantRecord('timetable_periods', $entry->period_id, $tenantId);
        $weekday = (int) date('N', strtotime($data['service_date']));
        abort_if($weekday !== (int) $entry->weekday, 422, 'The service date does not match the timetable weekday.');
        $timezone = config('app.timezone', 'Asia/Yangon');
        $startsAt = Carbon::parse($data['service_date'] . ' ' . $period->starts_at, $timezone);
        $endsAt = Carbon::parse($data['service_date'] . ' ' . $period->ends_at, $timezone);
        $result = DB::transaction(function () use ($data, $tenantId, $entry, $startsAt, $endsAt): array {
            $occurrence = $this->ensure('scheduled_lesson_occurrences', ['tenant_id' => $tenantId, 'timetable_entry_id' => $entry->id, 'service_date' => $data['service_date']], [
                'timetable_version_id' => $entry->timetable_version_id,
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'status' => 'scheduled',
            ]);
            $reservations = [];
            if (!empty($entry->teacher_employee_id)) $reservations[] = $this->ensure('schedule_resource_reservations', ['tenant_id' => $tenantId, 'occurrence_id' => $occurrence->id, 'resource_type' => 'teacher', 'resource_id' => $entry->teacher_employee_id], ['starts_at' => $startsAt, 'ends_at' => $endsAt, 'status' => 'active']);
            if (!empty($entry->room_id)) $reservations[] = $this->ensure('schedule_resource_reservations', ['tenant_id' => $tenantId, 'occurrence_id' => $occurrence->id, 'resource_type' => 'room', 'resource_id' => $entry->room_id], ['starts_at' => $startsAt, 'ends_at' => $endsAt, 'status' => 'active']);
            return ['occurrence' => $occurrence, 'reservations' => $reservations];
        });
        return response()->json(['success' => true, 'message' => 'Lesson occurrence scheduled.', 'data' => $result], 201);
    }

    public function registerFixedAsset(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'category_code' => ['required', 'string', 'max:60'],
            'category_name' => ['required', 'string', 'max:160'],
            'useful_life_months' => ['nullable', 'integer', 'min:1'],
            'asset_number' => ['required', 'string', 'max:100'],
            'name' => ['required', 'string', 'max:240'],
            'acquisition_cost' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'identifier_type' => ['nullable', 'string', 'max:30'],
            'identifier_value' => ['nullable', 'string', 'max:160'],
            'capitalization_date' => ['nullable', 'date'],
        ]);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $currency = strtoupper($data['currency']);
            $this->ensureCurrency($currency);
            $category = $this->ensure('asset_categories', ['tenant_id' => $tenantId, 'code' => $data['category_code']], ['name' => $data['category_name'], 'useful_life_months' => $data['useful_life_months'] ?? null]);
            $asset = $this->ensure('fixed_assets', ['tenant_id' => $tenantId, 'asset_number' => $data['asset_number']], ['category_id' => $category->id, 'name' => $data['name'], 'acquisition_cost' => $data['acquisition_cost'], 'currency' => $currency, 'status' => 'active']);
            $capitalization = $this->ensure('asset_capitalizations', ['tenant_id' => $tenantId, 'asset_id' => $asset->id], ['capitalization_date' => $data['capitalization_date'] ?? now()->toDateString(), 'amount' => $data['acquisition_cost'], 'journal_id' => null]);
            $book = $this->ensure('asset_books', ['tenant_id' => $tenantId, 'asset_id' => $asset->id, 'book_code' => 'MAIN'], ['accumulated_depreciation' => 0, 'net_book_value' => $data['acquisition_cost']]);
            $identifier = null;
            if (!empty($data['identifier_type']) && !empty($data['identifier_value'])) {
                $identifier = $this->ensure('asset_identifiers', ['tenant_id' => $tenantId, 'identifier_type' => $data['identifier_type'], 'identifier_value' => $data['identifier_value']], ['asset_id' => $asset->id]);
            }
            return ['asset' => $asset, 'category' => $category, 'capitalization' => $capitalization, 'book' => $book, 'identifier' => $identifier, 'registered_by' => $userId];
        });
        return response()->json(['success' => true, 'message' => 'Fixed asset registered.', 'data' => $result], 201);
    }

    public function depreciateFixedAsset(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'asset_id' => ['required', 'uuid'],
            'run_key' => ['required', 'string', 'max:100'],
            'policy_name' => ['required', 'string', 'max:160'],
            'method' => ['required', Rule::in(['straight_line'])],
            'useful_life_months' => ['required', 'integer', 'min:1'],
            'book_code' => ['sometimes', 'string', 'max:60'],
        ]);
        $asset = $this->tenantRecord('fixed_assets', $data['asset_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId, $asset): array {
            $bookCode = $data['book_code'] ?? 'MAIN';
            $book = $this->ensure('asset_books', ['tenant_id' => $tenantId, 'asset_id' => $asset->id, 'book_code' => $bookCode], ['accumulated_depreciation' => 0, 'net_book_value' => $asset->acquisition_cost]);
            $remaining = max(0, (float) $book->net_book_value);
            abort_if($remaining <= 0, 422, 'The asset has no depreciable value remaining.');
            $policy = $this->ensure('depreciation_policies', ['tenant_id' => $tenantId, 'name' => $data['policy_name']], ['method' => $data['method'], 'useful_life_months' => $data['useful_life_months']]);
            $accountingBook = $this->ensure('accounting_books', ['tenant_id' => $tenantId, 'code' => 'MAIN'], ['name' => 'Main accounting book', 'currency' => $asset->currency, 'status' => 'active']);
            $run = $this->ensure('depreciation_runs', ['tenant_id' => $tenantId, 'run_key' => $data['run_key']], ['book_id' => $accountingBook->id, 'period_id' => null, 'status' => 'posted']);
            $monthlyAmount = round((float) $asset->acquisition_cost / (int) $policy->useful_life_months, 4);
            $amount = min($remaining, $monthlyAmount);
            $entry = $this->ensure('depreciation_entries', ['tenant_id' => $tenantId, 'run_id' => $run->id, 'asset_id' => $asset->id], ['amount' => $amount, 'journal_id' => null]);
            $newAccumulated = (float) $book->accumulated_depreciation + $amount;
            DB::table('asset_books')->where('id', $book->id)->update(['accumulated_depreciation' => $newAccumulated, 'net_book_value' => max(0, (float) $asset->acquisition_cost - $newAccumulated)]);
            return ['policy' => $policy, 'run' => $run, 'entry' => $entry, 'book' => DB::table('asset_books')->where('id', $book->id)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Fixed asset depreciation posted.', 'data' => $result], 201);
    }

    public function disposeFixedAsset(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'asset_id' => ['required', 'uuid'],
            'disposal_date' => ['required', 'date'],
            'proceeds' => ['sometimes', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        $asset = $this->tenantRecord('fixed_assets', $data['asset_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId, $asset): array {
            $currency = strtoupper($data['currency'] ?? $asset->currency);
            $this->ensureCurrency($currency);
            $disposal = $this->ensure('asset_disposals', ['tenant_id' => $tenantId, 'asset_id' => $asset->id], ['disposal_date' => $data['disposal_date'], 'proceeds' => $data['proceeds'] ?? 0, 'currency' => $currency, 'reason' => $data['reason'], 'status' => 'approved']);
            DB::table('fixed_assets')->where('id', $asset->id)->where('tenant_id', $tenantId)->update(['status' => 'disposed']);
            return ['asset' => DB::table('fixed_assets')->where('id', $asset->id)->first(), 'disposal' => $disposal];
        });
        return response()->json(['success' => true, 'message' => 'Fixed asset disposed.', 'data' => $result], 201);
    }

    public function assignTransport(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'branch_id' => ['nullable', 'uuid'],
            'route_id' => ['nullable', 'uuid'],
            'start_on' => ['required', 'date'],
            'route_code' => ['nullable', 'string', 'max:80'],
            'route_name' => ['nullable', 'string', 'max:160'],
        ]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        if (!empty($data['branch_id'])) $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $route = !empty($data['route_id']) ? $this->tenantRecord('transport_routes', $data['route_id'], $tenantId) : $this->ensure('transport_routes', ['tenant_id' => $tenantId, 'code' => $data['route_code'] ?? 'GENERAL'], ['branch_id' => $data['branch_id'] ?? null, 'name' => $data['route_name'] ?? 'General route', 'status' => 'active']);
            $version = $this->ensure('transport_route_versions', ['tenant_id' => $tenantId, 'route_id' => $route->id, 'version' => 1], ['status' => 'published', 'effective_from' => $data['start_on']]);
            $subscription = $this->ensure('transport_subscriptions', ['tenant_id' => $tenantId, 'student_id' => $data['student_id'], 'route_id' => $route->id, 'start_on' => $data['start_on']], ['status' => 'active']);
            $assignment = $this->ensure('transport_student_assignments', ['tenant_id' => $tenantId, 'subscription_id' => $subscription->id, 'student_id' => $data['student_id'], 'route_version_id' => $version->id], ['status' => 'active']);
            return ['route' => $route, 'subscription' => $subscription, 'assignment' => $assignment];
        });
        return response()->json(['success' => true, 'message' => 'Student transport assignment saved.', 'data' => $result], 201);
    }

    public function dispatchTransportTrip(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'route_id' => ['required', 'uuid'],
            'vehicle_id' => ['nullable', 'uuid'],
            'vehicle_registration' => ['nullable', 'string', 'max:80'],
            'trip_date' => ['required', 'date'],
            'direction' => ['required', Rule::in(['pickup', 'dropoff', 'outbound', 'return'])],
            'scheduled_departure' => ['nullable', 'date'],
            'student_ids' => ['nullable', 'array'],
            'student_ids.*' => ['uuid'],
        ]);
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $route = $this->tenantRecord('transport_routes', $data['route_id'], $tenantId);
            $routeVersion = DB::table('transport_route_versions')->where('tenant_id', $tenantId)->where('route_id', $route->id)->whereIn('status', ['published', 'active'])->orderByDesc('version')->first();
            abort_if(!$routeVersion, 422, 'The route has no published version.');
            $vehicle = !empty($data['vehicle_id']) ? $this->tenantRecord('transport_vehicles', $data['vehicle_id'], $tenantId) : $this->ensure('transport_vehicles', ['tenant_id' => $tenantId, 'registration_number' => $data['vehicle_registration'] ?? 'AUTO-' . strtoupper(substr(str_replace('-', '', (string) $route->id), 0, 10))], ['branch_id' => $route->branch_id ?? null, 'display_name' => 'EDUCORE transport vehicle', 'status' => 'available']);
            $trip = $this->ensure('transport_trips', ['tenant_id' => $tenantId, 'route_version_id' => $routeVersion->id, 'vehicle_id' => $vehicle->id, 'trip_date' => $data['trip_date'], 'direction' => $data['direction']], ['scheduled_departure' => $data['scheduled_departure'] ?? null, 'status' => 'scheduled']);
            $assignments = DB::table('transport_student_assignments')->where('tenant_id', $tenantId)->where('route_version_id', $routeVersion->id)->where('status', 'active');
            if (!empty($data['student_ids'])) $assignments->whereIn('student_id', $data['student_ids']);
            $manifests = [];
            foreach ($assignments->get() as $assignment) {
                $manifest = $this->ensure('transport_trip_manifests', ['tenant_id' => $tenantId, 'trip_id' => $trip->id, 'student_id' => $assignment->student_id], ['assignment_id' => $assignment->id, 'manifest_status' => 'expected']);
                $manifests[] = $manifest;
            }
            return ['trip' => $trip, 'vehicle' => $vehicle, 'route_version' => $routeVersion, 'manifests' => $manifests];
        });
        return response()->json(['success' => true, 'message' => 'Transport trip dispatched with a tenant-scoped manifest.', 'data' => $result], 201);
    }

    public function recordTransportBoarding(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'trip_id' => ['required', 'uuid'],
            'manifest_id' => ['nullable', 'uuid', 'required_without:student_id'],
            'student_id' => ['nullable', 'uuid', 'required_without:manifest_id'],
            'stop_id' => ['nullable', 'uuid'],
            'event_key' => ['required', 'string', 'max:160'],
            'method' => ['nullable', 'string', 'max:30'],
        ]);
        $result = DB::transaction(function () use ($data, $tenantId, $request): array {
            $trip = $this->tenantRecord('transport_trips', $data['trip_id'], $tenantId);
            $manifest = !empty($data['manifest_id']) ? $this->tenantRecord('transport_trip_manifests', $data['manifest_id'], $tenantId) : DB::table('transport_trip_manifests')->where('tenant_id', $tenantId)->where('trip_id', $trip->id)->where('student_id', $data['student_id'])->first();
            abort_if(!$manifest || (string) $manifest->trip_id !== (string) $trip->id, 422, 'The student is not on this trip manifest.');
            if (!empty($data['stop_id'])) $this->tenantRecord('transport_stops', $data['stop_id'], $tenantId);
            $event = $this->ensure('transport_boarding_events', ['tenant_id' => $tenantId, 'event_key' => $data['event_key']], ['trip_id' => $trip->id, 'manifest_id' => $manifest->id, 'stop_id' => $data['stop_id'] ?? null, 'occurred_at' => now(), 'recorded_by' => $request->user()->getAuthIdentifier(), 'method' => $data['method'] ?? 'manual']);
            $attendance = $this->ensure('transport_attendance_records', ['tenant_id' => $tenantId, 'trip_id' => $trip->id, 'manifest_id' => $manifest->id], ['status' => 'boarded', 'recorded_at' => now()]);
            DB::table('transport_trip_manifests')->where('id', $manifest->id)->update(['manifest_status' => 'boarded']);
            return ['trip' => $trip, 'manifest' => DB::table('transport_trip_manifests')->where('id', $manifest->id)->first(), 'boarding' => $event, 'attendance' => $attendance];
        });
        return response()->json(['success' => true, 'message' => 'Transport boarding recorded.', 'data' => $result], 201);
    }

    public function recordTransportGpsPosition(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'vehicle_id' => ['required', 'uuid'],
            'device_id' => ['nullable', 'uuid'],
            'device_identifier' => ['nullable', 'string', 'max:180'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'recorded_at' => ['required', 'date'],
            'source' => ['required', 'string', 'max:40'],
            'accuracy_meters' => ['nullable', 'numeric', 'min:0'],
        ]);
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $vehicle = $this->tenantRecord('transport_vehicles', $data['vehicle_id'], $tenantId);
            $device = !empty($data['device_id']) ? $this->tenantRecord('transport_gps_devices', $data['device_id'], $tenantId) : $this->ensure('transport_gps_devices', ['tenant_id' => $tenantId, 'device_identifier' => $data['device_identifier'] ?? 'MANUAL-' . $vehicle->id], ['provider' => 'manual', 'status' => 'active']);
            $positionId = $this->insert('transport_gps_positions', ['tenant_id' => $tenantId, 'device_id' => $device->id, 'vehicle_id' => $vehicle->id, 'latitude' => $data['latitude'], 'longitude' => $data['longitude'], 'recorded_at' => $data['recorded_at'], 'source' => $data['source'], 'accuracy_meters' => $data['accuracy_meters'] ?? null]);
            $latest = ['tenant_id' => $tenantId, 'position_id' => $positionId, 'latitude' => $data['latitude'], 'longitude' => $data['longitude'], 'recorded_at' => $data['recorded_at'], 'freshness' => 'fresh'];
            $existing = DB::table('transport_vehicle_latest_positions')->where('vehicle_id', $vehicle->id)->first();
            if ($existing) DB::table('transport_vehicle_latest_positions')->where('vehicle_id', $vehicle->id)->update($latest);
            else DB::table('transport_vehicle_latest_positions')->insert(['vehicle_id' => $vehicle->id, ...$latest]);
            return ['position' => DB::table('transport_gps_positions')->where('id', $positionId)->first(), 'device' => $device, 'latest' => DB::table('transport_vehicle_latest_positions')->where('vehicle_id', $vehicle->id)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Transport GPS position recorded.', 'data' => $result], 201);
    }

    public function recordTransportDropoff(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'trip_id' => ['required', 'uuid'],
            'manifest_id' => ['required', 'uuid'],
            'event_key' => ['required', 'string', 'max:160'],
            'stop_id' => ['nullable', 'uuid'],
            'method' => ['required', 'string', 'max:30'],
        ]);
        $trip = $this->tenantRecord('transport_trips', $data['trip_id'], $tenantId);
        $manifest = $this->tenantRecord('transport_trip_manifests', $data['manifest_id'], $tenantId);
        abort_if((string) $manifest->trip_id !== (string) $trip->id, 422, 'The manifest is not assigned to this trip.');
        if (!empty($data['stop_id'])) $this->tenantRecord('transport_stops', $data['stop_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId, $trip, $manifest, $request): array {
            $dropoff = $this->ensure('transport_dropoff_events', ['tenant_id' => $tenantId, 'event_key' => $data['event_key']], [
                'trip_id' => $trip->id,
                'manifest_id' => $manifest->id,
                'stop_id' => $data['stop_id'] ?? null,
                'occurred_at' => now(),
                'recorded_by' => $request->user()->getAuthIdentifier(),
            ]);
            DB::table('transport_trip_manifests')->where('id', $manifest->id)->update(['manifest_status' => 'dropped_off']);
            $attendance = $this->ensure('transport_attendance_records', ['tenant_id' => $tenantId, 'trip_id' => $trip->id, 'manifest_id' => $manifest->id], ['status' => 'dropped_off', 'recorded_at' => now()]);
            $notification = $this->insert('transport_notification_events', ['tenant_id' => $tenantId, 'student_id' => $manifest->student_id, 'trip_id' => $trip->id, 'event_type' => 'dropoff.' . $data['method'], 'status' => 'queued', 'sent_at' => null]);
            return ['dropoff' => $dropoff, 'attendance' => $attendance, 'notification' => DB::table('transport_notification_events')->where('id', $notification)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Student drop-off recorded.', 'data' => $result], 201);
    }

    public function recordTransportGuardianHandover(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'dropoff_event_id' => ['required', 'uuid'],
            'guardian_id' => ['required', 'uuid'],
            'authorization_reference' => ['nullable', 'uuid'],
            'handover_method' => ['required', 'string', 'max:30'],
        ]);
        $dropoff = $this->tenantRecord('transport_dropoff_events', $data['dropoff_event_id'], $tenantId);
        $manifest = $this->tenantRecord('transport_trip_manifests', $dropoff->manifest_id, $tenantId);
        $this->tenantRecord('guardians', $data['guardian_id'], $tenantId);
        abort_if(!DB::table('student_guardians')->where('tenant_id', $tenantId)->where('student_id', $manifest->student_id)->where('guardian_id', $data['guardian_id'])->where('verification_status', 'approved')->where('pickup_authorized', true)->exists(), 422, 'Guardian is not authorized for this student handover.');
        $handover = DB::transaction(fn (): object => $this->ensure('transport_guardian_handovers', ['tenant_id' => $tenantId, 'dropoff_event_id' => $dropoff->id], ['guardian_id' => $data['guardian_id'], 'authorization_reference' => $data['authorization_reference'] ?? null, 'handover_method' => $data['handover_method'], 'handover_at' => now(), 'recorded_by' => $request->user()->getAuthIdentifier()]));
        return response()->json(['success' => true, 'message' => 'Guardian handover recorded.', 'data' => ['handover' => $handover]], 201);
    }

    public function recordTransportEta(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'trip_id' => ['required', 'uuid'],
            'stop_id' => ['nullable', 'uuid'],
            'stop_name' => ['nullable', 'string', 'max:180'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'eta_at' => ['required', 'date'],
            'confidence' => ['nullable', 'numeric', 'between:0,1'],
            'source' => ['required', 'string', 'max:50'],
        ]);
        $trip = $this->tenantRecord('transport_trips', $data['trip_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId, $trip): array {
            $stop = !empty($data['stop_id']) ? $this->tenantRecord('transport_stops', $data['stop_id'], $tenantId) : $this->ensure('transport_stops', ['tenant_id' => $tenantId, 'name' => $data['stop_name'] ?? 'Acceptance stop', 'latitude' => $data['latitude'] ?? 0, 'longitude' => $data['longitude'] ?? 0], ['branch_id' => null, 'address' => null, 'status' => 'active']);
            $eta = $this->insert('transport_eta_predictions', ['tenant_id' => $tenantId, 'trip_id' => $trip->id, 'stop_id' => $stop->id, 'predicted_at' => now(), 'eta_at' => $data['eta_at'], 'confidence' => $data['confidence'] ?? null, 'source' => $data['source']]);
            return ['stop' => $stop, 'prediction' => DB::table('transport_eta_predictions')->where('id', $eta)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Transport ETA recorded.', 'data' => $result], 201);
    }

    public function recordTransportMaintenance(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'vehicle_id' => ['required', 'uuid'],
            'schedule_name' => ['nullable', 'string', 'max:160'],
            'interval_days' => ['nullable', 'integer', 'min:1'],
            'interval_km' => ['nullable', 'numeric', 'min:0'],
            'performed_on' => ['required', 'date'],
            'cost' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
        ]);
        $vehicle = $this->tenantRecord('transport_vehicles', $data['vehicle_id'], $tenantId);
        abort_if(empty($data['interval_days']) && empty($data['interval_km']), 422, 'A maintenance interval is required.');
        $result = DB::transaction(function () use ($data, $tenantId, $vehicle): array {
            $currency = strtoupper($data['currency'] ?? 'MMK');
            $this->ensureCurrency($currency);
            $schedule = null;
            if (!empty($data['schedule_name'])) $schedule = $this->ensure('transport_maintenance_schedules', ['tenant_id' => $tenantId, 'vehicle_id' => $vehicle->id, 'name' => $data['schedule_name']], ['interval_days' => $data['interval_days'] ?? null, 'interval_km' => $data['interval_km'] ?? null, 'status' => 'active']);
            $record = $this->insert('transport_maintenance_records', ['tenant_id' => $tenantId, 'vehicle_id' => $vehicle->id, 'schedule_id' => $schedule?->id, 'performed_on' => $data['performed_on'], 'cost' => $data['cost'] ?? 0, 'currency' => $currency, 'status' => 'completed']);
            return ['schedule' => $schedule, 'record' => DB::table('transport_maintenance_records')->where('id', $record)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Transport maintenance recorded.', 'data' => $result], 201);
    }

    public function createTransportFee(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'subscription_id' => ['required', 'uuid'],
            'fee_code' => ['required', 'string', 'max:80'],
            'fee_name' => ['required', 'string', 'max:180'],
            'amount' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'invoice_number' => ['required', 'string', 'max:100'],
            'due_at' => ['nullable', 'date'],
        ]);
        $subscription = $this->tenantRecord('transport_subscriptions', $data['subscription_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId, $subscription): array {
            $currency = strtoupper($data['currency']);
            $this->ensureCurrency($currency);
            $fee = $this->ensure('transport_fee_structures', ['tenant_id' => $tenantId, 'code' => $data['fee_code']], ['name' => $data['fee_name'], 'amount' => $data['amount'], 'currency' => $currency, 'frequency' => 'monthly', 'status' => 'active']);
            $billing = $this->ensure('billing_accounts', ['tenant_id' => $tenantId, 'student_id' => $subscription->student_id, 'currency' => $currency], ['branch_id' => null, 'account_number' => 'BA-' . $subscription->student_id, 'status' => 'active']);
            $invoice = $this->ensure('invoices', ['tenant_id' => $tenantId, 'invoice_number' => $data['invoice_number']], ['branch_id' => null, 'billing_account_id' => $billing->id, 'currency' => $currency, 'subtotal' => $data['amount'], 'discount_total' => 0, 'total' => $data['amount'], 'balance' => $data['amount'], 'status' => 'issued', 'issued_at' => now(), 'due_at' => $data['due_at'] ?? null]);
            $item = $this->ensure('invoice_items', ['tenant_id' => $tenantId, 'invoice_id' => $invoice->id, 'description' => $data['fee_name']], ['fee_type_id' => null, 'quantity' => 1, 'unit_amount' => $data['amount'], 'amount' => $data['amount'], 'currency' => $currency]);
            $link = $this->ensure('transport_billing_links', ['tenant_id' => $tenantId, 'source_reference' => 'TRANSPORT-' . $subscription->id], ['subscription_id' => $subscription->id, 'invoice_id' => $invoice->id]);
            return ['fee' => $fee, 'billing_account' => $billing, 'invoice' => $invoice, 'item' => $item, 'billing_link' => $link];
        });
        return response()->json(['success' => true, 'message' => 'Transport fee billed.', 'data' => $result], 201);
    }

    public function recordStockMovement(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'item_id' => ['required', 'uuid'],
            'warehouse_id' => ['required', 'uuid'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'movement_type' => ['required', Rule::in(['receipt', 'issue', 'adjustment', 'transfer'])],
            'movement_number' => ['required', 'string', 'max:100'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);
        $this->tenantRecord('inventory_items', $data['item_id'], $tenantId);
        $this->tenantRecord('warehouses', $data['warehouse_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $location = $this->ensure('stock_locations', ['tenant_id' => $tenantId, 'warehouse_id' => $data['warehouse_id'], 'code' => 'DEFAULT'], ['name' => 'Default stock location']);
            $movement = $this->ensure('stock_movements', ['tenant_id' => $tenantId, 'movement_number' => $data['movement_number']], ['movement_type' => $data['movement_type'], 'status' => 'posted', 'created_by' => $userId]);
            $line = $this->ensure('stock_movement_lines', ['tenant_id' => $tenantId, 'movement_id' => $movement->id, 'item_id' => $data['item_id']], ['to_location_id' => in_array($data['movement_type'], ['receipt', 'adjustment', 'transfer'], true) ? $location->id : null, 'from_location_id' => $data['movement_type'] === 'issue' ? $location->id : null, 'quantity' => $data['quantity'], 'unit_cost' => $data['unit_cost'] ?? null, 'currency' => 'MMK']);
            return ['movement' => $movement, 'line' => $line, 'location' => $location];
        });
        return response()->json(['success' => true, 'message' => 'Stock movement posted.', 'data' => $result], 201);
    }

    public function createPurchaseOrder(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'supplier_id' => ['nullable', 'uuid'],
            'supplier_code' => ['nullable', 'string', 'max:80'],
            'supplier_name' => ['nullable', 'string', 'max:200'],
            'item_id' => ['required', 'uuid'],
            'order_number' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_amount' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
        ]);
        $this->tenantRecord('inventory_items', $data['item_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $supplier = !empty($data['supplier_id']) ? $this->tenantRecord('suppliers', $data['supplier_id'], $tenantId) : $this->ensure('suppliers', ['tenant_id' => $tenantId, 'code' => $data['supplier_code'] ?? 'GENERAL'], ['name' => $data['supplier_name'] ?? 'General supplier', 'status' => 'active']);
            $currency = strtoupper($data['currency']);
            $this->ensureCurrency($currency);
            $total = (float) $data['quantity'] * (float) $data['unit_amount'];
            $order = $this->ensure('purchase_orders', ['tenant_id' => $tenantId, 'order_number' => $data['order_number']], ['supplier_id' => $supplier->id, 'currency' => $currency, 'total_amount' => $total, 'status' => 'approved']);
            $line = $this->ensure('purchase_order_items', ['tenant_id' => $tenantId, 'order_id' => $order->id, 'item_id' => $data['item_id']], ['quantity' => $data['quantity'], 'unit_amount' => $data['unit_amount']]);
            $approval = $this->ensure('purchase_approvals', ['tenant_id' => $tenantId, 'purchase_order_id' => $order->id], ['approver_id' => null, 'decision' => 'approved', 'decided_at' => now()]);
            return ['order' => $order, 'line' => $line, 'approval' => $approval, 'supplier' => $supplier];
        });
        return response()->json(['success' => true, 'message' => 'Purchase order created and approved.', 'data' => $result], 201);
    }

    public function receiveGoods(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'purchase_order_id' => ['required', 'uuid'],
            'warehouse_id' => ['required', 'uuid'],
            'item_id' => ['required', 'uuid'],
            'receipt_number' => ['required', 'string', 'max:100'],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);
        $this->tenantRecord('purchase_orders', $data['purchase_order_id'], $tenantId);
        $this->tenantRecord('warehouses', $data['warehouse_id'], $tenantId);
        $this->tenantRecord('inventory_items', $data['item_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $order = DB::table('purchase_orders')->where('tenant_id', $tenantId)->where('id', $data['purchase_order_id'])->lockForUpdate()->first();
            $line = DB::table('purchase_order_items')->where('tenant_id', $tenantId)->where('order_id', $order->id)->where('item_id', $data['item_id'])->first();
            abort_if(!$line, 422, 'The item is not present on the purchase order.');
            $received = (float) DB::table('goods_receipt_items as gri')->join('goods_receipts as gr', 'gr.id', '=', 'gri.receipt_id')->where('gri.tenant_id', $tenantId)->where('gr.purchase_order_id', $order->id)->where('gri.item_id', $data['item_id'])->sum('gri.quantity');
            abort_if($received + (float) $data['quantity'] > (float) $line->quantity, 422, 'Received quantity exceeds the purchase order quantity.');
            $receipt = $this->ensure('goods_receipts', ['tenant_id' => $tenantId, 'receipt_number' => $data['receipt_number']], ['purchase_order_id' => $order->id, 'received_at' => now(), 'status' => 'received']);
            $receiptItem = $this->ensure('goods_receipt_items', ['tenant_id' => $tenantId, 'receipt_id' => $receipt->id, 'item_id' => $data['item_id']], ['quantity' => $data['quantity']]);
            $inspection = $this->ensure('goods_inspections', ['tenant_id' => $tenantId, 'receipt_id' => $receipt->id], ['inspector_id' => $userId, 'result' => 'accepted', 'inspected_at' => now()]);
            $location = $this->ensure('stock_locations', ['tenant_id' => $tenantId, 'warehouse_id' => $data['warehouse_id'], 'code' => 'DEFAULT'], ['name' => 'Default stock location']);
            $movement = $this->ensure('stock_movements', ['tenant_id' => $tenantId, 'source_type' => 'purchase_receipt', 'source_id' => $receipt->id], ['movement_number' => 'GR-' . $receipt->id, 'movement_type' => 'receipt', 'status' => 'posted', 'created_by' => $userId]);
            $movementLine = $this->ensure('stock_movement_lines', ['tenant_id' => $tenantId, 'movement_id' => $movement->id, 'item_id' => $data['item_id']], ['to_location_id' => $location->id, 'from_location_id' => null, 'quantity' => $data['quantity'], 'unit_cost' => $data['unit_cost'] ?? $line->unit_amount, 'currency' => $order->currency]);
            $unitCost = (float) ($data['unit_cost'] ?? $line->unit_amount ?? 0);
            $projection = DB::table('stock_balance_projections')->where('tenant_id', $tenantId)->where('item_id', $data['item_id'])->where('location_id', $location->id)->whereNull('batch_id')->lockForUpdate()->first();
            if ($projection) DB::table('stock_balance_projections')->where('id', $projection->id)->update(['quantity' => (float) $projection->quantity + (float) $data['quantity'], 'value' => (float) $projection->value + ((float) $data['quantity'] * $unitCost)]);
            else DB::table('stock_balance_projections')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'item_id' => $data['item_id'], 'location_id' => $location->id, 'batch_id' => null, 'quantity' => $data['quantity'], 'value' => (float) $data['quantity'] * $unitCost]);
            return ['order' => $order, 'receipt' => $receipt, 'receipt_item' => $receiptItem, 'inspection' => $inspection, 'movement' => $movement, 'movement_line' => $movementLine, 'location' => $location, 'projection' => DB::table('stock_balance_projections')->where('tenant_id', $tenantId)->where('item_id', $data['item_id'])->where('location_id', $location->id)->whereNull('batch_id')->first()];
        });
        return response()->json(['success' => true, 'message' => 'Goods received and stock balance updated.', 'data' => $result], 201);
    }

    public function borrowBook(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'branch_id' => ['nullable', 'uuid'],
            'library_id' => ['nullable', 'uuid'],
            'membership_id' => ['nullable', 'uuid'],
            'copy_id' => ['nullable', 'uuid'],
            'title' => ['nullable', 'string', 'max:255'],
            'due_on' => ['required', 'date', 'after_or_equal:today'],
        ]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        if (!empty($data['branch_id'])) $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $library = !empty($data['library_id']) ? $this->tenantRecord('libraries', $data['library_id'], $tenantId) : $this->ensure('libraries', ['tenant_id' => $tenantId, 'code' => 'MAIN'], ['branch_id' => $data['branch_id'] ?? null, 'name' => 'Main library', 'status' => 'active']);
            $membership = !empty($data['membership_id']) ? $this->tenantRecord('library_memberships', $data['membership_id'], $tenantId) : null;
            $copy = !empty($data['copy_id']) ? $this->tenantRecord('book_copies', $data['copy_id'], $tenantId) : null;
            if (!$copy) {
                $title = $this->ensure('book_titles', ['tenant_id' => $tenantId, 'title' => $data['title'] ?? 'General library book'], ['status' => 'active']);
                $publisher = $this->ensure('book_publishers', ['tenant_id' => $tenantId, 'normalized_name' => 'EDUCORE'], ['name' => 'EDUCORE Press']);
                $edition = $this->ensure('book_editions', ['tenant_id' => $tenantId, 'title_id' => $title->id, 'edition_label' => '1'], ['publisher_id' => $publisher->id, 'format' => 'print']);
                $copy = $this->ensure('book_copies', ['tenant_id' => $tenantId, 'accession_number' => 'AUTO-' . strtoupper(substr(str_replace('-', '', (string) $title->id), 0, 10))], ['library_id' => $library->id, 'edition_id' => $edition->id, 'barcode' => 'BC-' . strtoupper(substr(str_replace('-', '', (string) $title->id), 0, 10)), 'condition_code' => 'good', 'status' => 'available']);
            }
            abort_if((string) $copy->status !== 'available', 422, 'The selected book copy is not available.');
            if (!$membership) {
                $membershipType = $this->ensure('library_membership_types', ['tenant_id' => $tenantId, 'code' => 'STUDENT'], ['name' => 'Student membership', 'loan_limit' => 5]);
                $membership = $this->ensure('library_memberships', ['tenant_id' => $tenantId, 'library_id' => $library->id, 'member_type' => 'student', 'member_id' => $data['student_id'], 'starts_on' => now()->toDateString()], ['membership_type_id' => $membershipType->id, 'status' => 'active']);
            }
            $loanId = $this->insert('library_loans', ['tenant_id' => $tenantId, 'library_id' => $library->id, 'membership_id' => $membership->id, 'copy_id' => $copy->id, 'due_on' => $data['due_on'], 'status' => 'active']);
            DB::table('book_copies')->where('tenant_id', $tenantId)->where('id', $copy->id)->update(['status' => 'on_loan']);
            return ['loan' => DB::table('library_loans')->where('id', $loanId)->first(), 'copy' => DB::table('book_copies')->where('id', $copy->id)->first(), 'membership' => $membership];
        });
        return response()->json(['success' => true, 'message' => 'Book checked out.', 'data' => $result], 201);
    }

    public function returnBook(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['loan_id' => ['required', 'uuid'], 'condition_code' => ['nullable', 'string', 'max:40'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $result = DB::transaction(function () use ($data, $tenantId, $request): array {
            $loan = $this->tenantRecord('library_loans', $data['loan_id'], $tenantId);
            abort_if((string) $loan->status !== 'active', 422, 'The library loan is already closed.');
            $returnId = $this->insert('library_returns', ['tenant_id' => $tenantId, 'loan_id' => $loan->id, 'returned_by' => $request->user()->getAuthIdentifier(), 'condition_code' => $data['condition_code'] ?? 'good', 'notes' => $data['notes'] ?? null]);
            DB::table('library_loans')->where('id', $loan->id)->update(['status' => 'returned', 'returned_at' => now()]);
            DB::table('book_copies')->where('tenant_id', $tenantId)->where('id', $loan->copy_id)->update(['status' => 'available', 'condition_code' => $data['condition_code'] ?? 'good']);
            return ['loan' => DB::table('library_loans')->where('id', $loan->id)->first(), 'return' => DB::table('library_returns')->where('id', $returnId)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Book returned.', 'data' => $result], 201);
    }

    public function renewBook(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['loan_id' => ['required', 'uuid'], 'new_due_on' => ['required', 'date']]);
        $result = DB::transaction(function () use ($data, $tenantId, $request): array {
            $loan = DB::table('library_loans')->where('tenant_id', $tenantId)->where('id', $data['loan_id'])->lockForUpdate()->first();
            abort_if(!$loan, 404, 'Library loan not found.');
            abort_unless(in_array((string) $loan->status, ['active', 'overdue'], true), 422, 'Only an active or overdue loan can be renewed.');
            abort_if((string) $data['new_due_on'] <= (string) $loan->due_on, 422, 'The renewed due date must be later than the current due date.');
            $renewalId = $this->insert('library_loan_renewals', ['tenant_id' => $tenantId, 'loan_id' => $loan->id, 'old_due_on' => $loan->due_on, 'new_due_on' => $data['new_due_on'], 'renewed_by' => $request->user()->getAuthIdentifier()]);
            DB::table('library_loans')->where('tenant_id', $tenantId)->where('id', $loan->id)->update(['due_on' => $data['new_due_on'], 'status' => 'active']);
            return ['loan' => DB::table('library_loans')->where('id', $loan->id)->first(), 'renewal' => DB::table('library_loan_renewals')->where('id', $renewalId)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Library loan renewed.', 'data' => $result], 201);
    }

    public function reserveBook(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'student_id' => ['required', 'uuid'],
            'library_id' => ['nullable', 'uuid'],
            'membership_id' => ['nullable', 'uuid'],
            'title_id' => ['nullable', 'uuid', 'required_without:title'],
            'title' => ['nullable', 'string', 'max:300', 'required_without:title_id'],
            'edition_id' => ['nullable', 'uuid'],
            'expires_at' => ['nullable', 'date'],
        ]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $library = !empty($data['library_id']) ? $this->tenantRecord('libraries', $data['library_id'], $tenantId) : $this->ensure('libraries', ['tenant_id' => $tenantId, 'code' => 'MAIN'], ['branch_id' => null, 'name' => 'Main library', 'status' => 'active']);
            $membership = !empty($data['membership_id']) ? $this->tenantRecord('library_memberships', $data['membership_id'], $tenantId) : null;
            if (!$membership) {
                $membershipType = $this->ensure('library_membership_types', ['tenant_id' => $tenantId, 'code' => 'STUDENT'], ['name' => 'Student membership', 'loan_limit' => 5]);
                $membership = $this->ensure('library_memberships', ['tenant_id' => $tenantId, 'library_id' => $library->id, 'member_type' => 'student', 'member_id' => $data['student_id'], 'starts_on' => now()->toDateString()], ['membership_type_id' => $membershipType->id, 'status' => 'active']);
            }
            $title = !empty($data['title_id']) ? $this->tenantRecord('book_titles', $data['title_id'], $tenantId) : $this->ensure('book_titles', ['tenant_id' => $tenantId, 'title' => $data['title']], ['status' => 'active']);
            $editionId = $data['edition_id'] ?? null;
            if ($editionId) $this->tenantRecord('book_editions', $editionId, $tenantId);
            $existing = DB::table('library_reservations')->where('tenant_id', $tenantId)->where('membership_id', $membership->id)->where('title_id', $title->id)->whereIn('status', ['pending', 'ready'])->first();
            abort_if($existing, 422, 'An active reservation already exists for this member and title.');
            $reservationId = $this->insert('library_reservations', ['tenant_id' => $tenantId, 'library_id' => $library->id, 'membership_id' => $membership->id, 'title_id' => $title->id, 'edition_id' => $editionId, 'status' => 'pending', 'reserved_at' => now(), 'expires_at' => $data['expires_at'] ?? null]);
            $position = ((int) DB::table('library_waiting_list_entries')->where('tenant_id', $tenantId)->where('status', 'waiting')->max('position')) + 1;
            $waitingId = $this->insert('library_waiting_list_entries', ['tenant_id' => $tenantId, 'reservation_id' => $reservationId, 'position' => $position, 'status' => 'waiting']);
            return ['reservation' => DB::table('library_reservations')->where('id', $reservationId)->first(), 'waiting_list' => DB::table('library_waiting_list_entries')->where('id', $waitingId)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Book reservation created.', 'data' => $result], 201);
    }

    public function assessLibraryFine(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'loan_id' => ['required', 'uuid'],
            'amount' => ['nullable', 'numeric', 'gt:0'],
            'policy_code' => ['nullable', 'string', 'max:60'],
            'daily_amount' => ['nullable', 'numeric', 'gt:0'],
            'currency' => ['nullable', 'string', 'size:3'],
            'invoice_id' => ['nullable', 'uuid'],
        ]);
        abort_if(empty($data['amount']) && empty($data['policy_code']), 422, 'Provide a fine amount or a fine policy code.');
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $loan = DB::table('library_loans')->where('tenant_id', $tenantId)->where('id', $data['loan_id'])->lockForUpdate()->first();
            abort_if(!$loan, 404, 'Library loan not found.');
            $existing = DB::table('library_fine_assessments')->where('tenant_id', $tenantId)->where('loan_id', $loan->id)->first();
            if ($existing) return ['fine' => $existing, 'policy' => null, 'billing_link' => null];
            $policy = null;
            if (!empty($data['policy_code'])) {
                $policy = $this->ensure('library_fine_policies', ['tenant_id' => $tenantId, 'code' => $data['policy_code']], ['daily_amount' => $data['daily_amount'] ?? 0, 'currency' => strtoupper((string) ($data['currency'] ?? 'MMK')), 'status' => 'active']);
                $this->ensureCurrency((string) $policy->currency);
            }
            $currency = strtoupper((string) ($data['currency'] ?? $policy->currency ?? 'MMK'));
            $this->ensureCurrency($currency);
            $amount = isset($data['amount']) ? (float) $data['amount'] : 0.0;
            if ($amount <= 0 && $policy) {
                $due = \Illuminate\Support\Carbon::parse($loan->due_on);
                $end = !empty($loan->returned_at) ? \Illuminate\Support\Carbon::parse($loan->returned_at) : now();
                $daysLate = max(0, $due->diffInDays($end, false));
                $amount = round($daysLate * (float) $policy->daily_amount, 4);
            }
            abort_if($amount <= 0, 422, 'The fine amount must be greater than zero.');
            if (!empty($data['invoice_id'])) $this->tenantRecord('invoices', $data['invoice_id'], $tenantId);
            $fineId = $this->insert('library_fine_assessments', ['tenant_id' => $tenantId, 'loan_id' => $loan->id, 'membership_id' => $loan->membership_id, 'amount' => $amount, 'currency' => $currency, 'status' => 'assessed', 'invoice_id' => $data['invoice_id'] ?? null]);
            $billingLink = null;
            if (!empty($data['invoice_id'])) $billingLink = $this->ensure('library_billing_links', ['tenant_id' => $tenantId, 'source_type' => 'fine', 'source_id' => $fineId], ['invoice_id' => $data['invoice_id'], 'fine_id' => $fineId]);
            return ['fine' => DB::table('library_fine_assessments')->where('id', $fineId)->first(), 'policy' => $policy, 'billing_link' => $billingLink];
        });
        return response()->json(['success' => true, 'message' => 'Library fine assessed.', 'data' => $result], 201);
    }

    public function allocateHostelBed(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['student_id' => ['required', 'uuid'], 'branch_id' => ['nullable', 'uuid'], 'bed_id' => ['nullable', 'uuid'], 'starts_on' => ['required', 'date'], 'hostel_code' => ['nullable', 'string', 'max:80'], 'room_number' => ['nullable', 'string', 'max:40']]);
        $this->tenantRecord('students', $data['student_id'], $tenantId);
        if (!empty($data['branch_id'])) $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $hostel = $this->ensure('hostels', ['tenant_id' => $tenantId, 'code' => $data['hostel_code'] ?? 'MAIN'], ['branch_id' => $data['branch_id'] ?? null, 'name' => 'Main hostel', 'status' => 'active']);
            $building = $this->ensure('hostel_buildings', ['tenant_id' => $tenantId, 'hostel_id' => $hostel->id, 'code' => 'A'], ['name' => 'Building A']);
            $block = $this->ensure('hostel_blocks', ['tenant_id' => $tenantId, 'building_id' => $building->id, 'code' => 'A'], ['name' => 'Block A']);
            $floor = $this->ensure('hostel_floors', ['tenant_id' => $tenantId, 'block_id' => $block->id, 'floor_number' => 1], ['name' => 'Ground floor']);
            $roomType = $this->ensure('hostel_room_types', ['tenant_id' => $tenantId, 'code' => 'STANDARD'], ['name' => 'Standard room', 'capacity' => 4, 'status' => 'active']);
            $room = $this->ensure('hostel_rooms', ['tenant_id' => $tenantId, 'floor_id' => $floor->id, 'room_number' => $data['room_number'] ?? '101'], ['room_type_id' => $roomType->id, 'status' => 'available']);
            $bed = !empty($data['bed_id']) ? $this->tenantRecord('hostel_beds', $data['bed_id'], $tenantId) : $this->ensure('hostel_beds', ['tenant_id' => $tenantId, 'room_id' => $room->id, 'bed_code' => 'BED-1'], ['status' => 'available']);
            abort_if((string) $bed->status !== 'available', 422, 'The selected hostel bed is not available.');
            $residency = $this->ensure('hostel_residencies', ['tenant_id' => $tenantId, 'hostel_id' => $hostel->id, 'student_id' => $data['student_id'], 'starts_on' => $data['starts_on']], ['status' => 'active']);
            $allocation = $this->ensure('hostel_bed_allocations', ['tenant_id' => $tenantId, 'residency_id' => $residency->id, 'bed_id' => $bed->id, 'starts_on' => $data['starts_on']], ['status' => 'active']);
            DB::table('hostel_beds')->where('tenant_id', $tenantId)->where('id', $bed->id)->update(['status' => 'occupied']);
            return ['hostel' => $hostel, 'residency' => $residency, 'allocation' => $allocation, 'bed' => DB::table('hostel_beds')->where('id', $bed->id)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Hostel bed allocated.', 'data' => $result], 201);
    }

    public function recordHostelRollCall(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'hostel_id' => ['required', 'uuid'],
            'residency_id' => ['required', 'uuid'],
            'session_date' => ['required', 'date'],
            'session_type' => ['required', 'string', 'max:30'],
            'status' => ['required', Rule::in(['present', 'absent', 'late', 'excused'])],
        ]);
        $this->tenantRecord('hostels', $data['hostel_id'], $tenantId);
        $residency = $this->tenantRecord('hostel_residencies', $data['residency_id'], $tenantId);
        abort_if((string) $residency->hostel_id !== (string) $data['hostel_id'], 422, 'The residency does not belong to the selected hostel.');
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $session = $this->ensure('hostel_roll_call_sessions', ['tenant_id' => $tenantId, 'hostel_id' => $data['hostel_id'], 'session_date' => $data['session_date'], 'session_type' => $data['session_type']], ['opened_by' => $userId, 'status' => 'open']);
            $record = $this->ensure('hostel_roll_call_records', ['tenant_id' => $tenantId, 'session_id' => $session->id, 'residency_id' => $data['residency_id']], ['status' => $data['status'], 'recorded_at' => now()]);
            DB::table('hostel_roll_call_records')->where('id', $record->id)->update(['status' => $data['status'], 'recorded_at' => now()]);
            return ['session' => DB::table('hostel_roll_call_sessions')->where('id', $session->id)->first(), 'record' => DB::table('hostel_roll_call_records')->where('id', $record->id)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Hostel roll-call status recorded.', 'data' => $result], 201);
    }

    public function reportHostelIncident(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'hostel_id' => ['required', 'uuid'],
            'residency_id' => ['nullable', 'uuid'],
            'incident_type' => ['required', 'string', 'max:50'],
            'severity' => ['required', Rule::in(['low', 'medium', 'high', 'critical'])],
            'description' => ['required', 'string', 'max:10000'],
        ]);
        $this->tenantRecord('hostels', $data['hostel_id'], $tenantId);
        if (!empty($data['residency_id'])) {
            $residency = $this->tenantRecord('hostel_residencies', $data['residency_id'], $tenantId);
            abort_if((string) $residency->hostel_id !== (string) $data['hostel_id'], 422, 'The residency does not belong to the selected hostel.');
        }
        $incidentId = $this->insert('hostel_incidents', ['tenant_id' => $tenantId, 'hostel_id' => $data['hostel_id'], 'residency_id' => $data['residency_id'] ?? null, 'incident_type' => $data['incident_type'], 'severity' => $data['severity'], 'description' => $data['description'], 'status' => 'open', 'reported_by' => $request->user()->getAuthIdentifier()]);
        return response()->json(['success' => true, 'message' => 'Hostel incident reported.', 'data' => ['incident' => DB::table('hostel_incidents')->where('id', $incidentId)->first()]], 201);
    }

    public function recordHostelGuardianHandover(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['residency_id' => ['required', 'uuid'], 'guardian_id' => ['required', 'uuid'], 'authorization_reference' => ['nullable', 'uuid']]);
        $residency = $this->tenantRecord('hostel_residencies', $data['residency_id'], $tenantId);
        $this->tenantRecord('guardians', $data['guardian_id'], $tenantId);
        abort_if(!DB::table('student_guardians')->where('tenant_id', $tenantId)->where('student_id', $residency->student_id)->where('guardian_id', $data['guardian_id'])->where('verification_status', 'approved')->where('pickup_authorized', true)->exists(), 422, 'Guardian is not authorized for this hostel handover.');
        $handoverId = $this->insert('hostel_guardian_handovers', ['tenant_id' => $tenantId, 'residency_id' => $residency->id, 'guardian_id' => $data['guardian_id'], 'authorization_reference' => $data['authorization_reference'] ?? null, 'handed_over_at' => now(), 'recorded_by' => $request->user()->getAuthIdentifier()]);
        return response()->json(['success' => true, 'message' => 'Hostel guardian handover recorded.', 'data' => ['handover' => DB::table('hostel_guardian_handovers')->where('id', $handoverId)->first()]], 201);
    }

    public function startHostelEmergencyMuster(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['hostel_id' => ['required', 'uuid'], 'incident_id' => ['nullable', 'uuid'], 'event_type' => ['required', 'string', 'max:50'], 'residency_id' => ['nullable', 'uuid'], 'muster_status' => ['sometimes', Rule::in(['present', 'absent', 'unaccounted'])]]);
        $this->tenantRecord('hostels', $data['hostel_id'], $tenantId);
        if (!empty($data['incident_id'])) {
            $incident = $this->tenantRecord('hostel_incidents', $data['incident_id'], $tenantId);
            abort_if((string) $incident->hostel_id !== (string) $data['hostel_id'], 422, 'The incident does not belong to the selected hostel.');
        }
        if (!empty($data['residency_id'])) $this->tenantRecord('hostel_residencies', $data['residency_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $emergency = $this->insert('hostel_emergency_events', ['tenant_id' => $tenantId, 'hostel_id' => $data['hostel_id'], 'incident_id' => $data['incident_id'] ?? null, 'event_type' => $data['event_type'], 'status' => 'initiated', 'initiated_at' => now()]);
            $muster = $this->insert('hostel_muster_sessions', ['tenant_id' => $tenantId, 'hostel_id' => $data['hostel_id'], 'emergency_id' => $emergency, 'started_at' => now(), 'status' => 'open']);
            $record = null;
            if (!empty($data['residency_id'])) {
                $recordId = $this->insert('hostel_muster_records', ['tenant_id' => $tenantId, 'muster_id' => $muster, 'residency_id' => $data['residency_id'], 'status' => $data['muster_status'] ?? 'present', 'recorded_at' => now()]);
                $record = DB::table('hostel_muster_records')->where('id', $recordId)->first();
            }
            return ['emergency' => DB::table('hostel_emergency_events')->where('id', $emergency)->first(), 'muster' => DB::table('hostel_muster_sessions')->where('id', $muster)->first(), 'record' => $record];
        });
        return response()->json(['success' => true, 'message' => 'Hostel emergency muster started.', 'data' => $result], 201);
    }

    public function createHostelFee(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['residency_id' => ['required', 'uuid'], 'fee_code' => ['required', 'string', 'max:80'], 'fee_name' => ['required', 'string', 'max:180'], 'amount' => ['required', 'numeric', 'min:0'], 'currency' => ['required', 'string', 'size:3'], 'deposit_amount' => ['nullable', 'numeric', 'gt:0'], 'invoice_number' => ['required', 'string', 'max:100'], 'due_at' => ['nullable', 'date']]);
        $residency = $this->tenantRecord('hostel_residencies', $data['residency_id'], $tenantId);
        $result = DB::transaction(function () use ($data, $tenantId, $residency): array {
            $currency = strtoupper($data['currency']);
            $this->ensureCurrency($currency);
            $structure = $this->ensure('hostel_fee_structures', ['tenant_id' => $tenantId, 'code' => $data['fee_code']], ['name' => $data['fee_name'], 'status' => 'active']);
            $version = $this->ensure('hostel_fee_versions', ['tenant_id' => $tenantId, 'structure_id' => $structure->id, 'version' => 1], ['amount' => $data['amount'], 'currency' => $currency, 'effective_from' => now()->toDateString(), 'status' => 'active']);
            $deposit = null;
            if (!empty($data['deposit_amount'])) $deposit = $this->ensure('hostel_deposit_requirements', ['tenant_id' => $tenantId, 'structure_id' => $structure->id], ['amount' => $data['deposit_amount'], 'currency' => $currency, 'refundable' => true, 'status' => 'active']);
            $billing = $this->ensure('billing_accounts', ['tenant_id' => $tenantId, 'student_id' => $residency->student_id, 'currency' => $currency], ['branch_id' => null, 'account_number' => 'BA-' . $residency->student_id, 'status' => 'active']);
            $invoice = $this->ensure('invoices', ['tenant_id' => $tenantId, 'invoice_number' => $data['invoice_number']], ['branch_id' => null, 'billing_account_id' => $billing->id, 'currency' => $currency, 'subtotal' => $data['amount'], 'discount_total' => 0, 'total' => $data['amount'], 'balance' => $data['amount'], 'status' => 'issued', 'issued_at' => now(), 'due_at' => $data['due_at'] ?? null]);
            $item = $this->ensure('invoice_items', ['tenant_id' => $tenantId, 'invoice_id' => $invoice->id, 'description' => $data['fee_name']], ['fee_type_id' => null, 'quantity' => 1, 'unit_amount' => $data['amount'], 'amount' => $data['amount'], 'currency' => $currency]);
            $link = $this->ensure('hostel_billing_links', ['tenant_id' => $tenantId, 'source_type' => 'residency_fee', 'source_id' => $residency->id], ['invoice_id' => $invoice->id]);
            return ['structure' => $structure, 'version' => $version, 'deposit' => $deposit, 'invoice' => $invoice, 'item' => $item, 'billing_link' => $link];
        });
        return response()->json(['success' => true, 'message' => 'Hostel fee billed.', 'data' => $result], 201);
    }

    public function generateAccountingReport(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'report_type' => ['required', Rule::in(['trial_balance', 'general_ledger', 'income_statement', 'balance_sheet', 'cash_flow'])],
            'from_date' => ['nullable', 'date'],
            'to_date' => ['nullable', 'date', 'after_or_equal:from_date'],
        ]);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $query = DB::table('journal_entry_lines as jel')
                ->join('journal_entries as je', 'je.id', '=', 'jel.journal_id')
                ->join('chart_of_accounts as coa', 'coa.id', '=', 'jel.account_id')
                ->where('jel.tenant_id', $tenantId)
                ->where('je.tenant_id', $tenantId)
                ->where('je.status', 'posted');
            if (!empty($data['from_date'])) $query->whereDate('je.business_date', '>=', $data['from_date']);
            if (!empty($data['to_date'])) $query->whereDate('je.business_date', '<=', $data['to_date']);
            $rows = $query->select('coa.id', 'coa.code', 'coa.name')->selectRaw('SUM(jel.debit) as debit_total, SUM(jel.credit) as credit_total')->groupBy('coa.id', 'coa.code', 'coa.name')->orderBy('coa.code')->get();
            $totalDebit = round((float) $rows->sum(fn ($row): float => (float) $row->debit_total), 4);
            $totalCredit = round((float) $rows->sum(fn ($row): float => (float) $row->credit_total), 4);
            $jobId = $this->insert('accounting_report_jobs', ['tenant_id' => $tenantId, 'requested_by' => $userId, 'report_type' => $data['report_type'], 'filters' => json_encode(['from_date' => $data['from_date'] ?? null, 'to_date' => $data['to_date'] ?? null], JSON_THROW_ON_ERROR), 'storage_key' => null, 'status' => 'completed', 'expires_at' => now()->addDays(7)]);
            return ['job' => DB::table('accounting_report_jobs')->where('id', $jobId)->first(), 'rows' => $rows, 'totals' => ['debit' => $totalDebit, 'credit' => $totalCredit, 'balanced' => abs($totalDebit - $totalCredit) < 0.0001]];
        });
        return response()->json(['success' => true, 'message' => 'Accounting report generated from posted journal entries.', 'data' => $result], 201);
    }

    public function runPayroll(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'employee_id' => ['required', 'uuid'],
            'period_code' => ['nullable', 'string', 'max:60'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'pay_on' => ['required', 'date'],
            'run_number' => ['required', 'string', 'max:100'],
            'gross_amount' => ['required', 'numeric', 'min:0'],
            'deduction_amount' => ['nullable', 'numeric', 'min:0'],
            'employer_amount' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
        ]);
        $this->tenantRecord('employees', $data['employee_id'], $tenantId);
        abort_if((float) ($data['deduction_amount'] ?? 0) > (float) $data['gross_amount'], 422, 'Deductions cannot exceed gross pay.');
        $result = DB::transaction(function () use ($data, $tenantId): array {
            $period = $this->ensure('payroll_periods', ['tenant_id' => $tenantId, 'code' => $data['period_code'] ?? 'PERIOD-' . $data['starts_on']], ['starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'pay_on' => $data['pay_on'], 'status' => 'open']);
            $inputHash = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
            $run = $this->ensure('payroll_runs', ['tenant_id' => $tenantId, 'payroll_period_id' => $period->id, 'run_number' => $data['run_number']], ['input_hash' => $inputHash, 'status' => 'calculated']);
            $this->ensure('payroll_run_employees', ['tenant_id' => $tenantId, 'payroll_run_id' => $run->id, 'employee_id' => $data['employee_id']], ['status' => 'included']);
            $gross = (float) $data['gross_amount'];
            $deduction = (float) ($data['deduction_amount'] ?? 0);
            $entry = $this->ensure('payroll_entries', ['tenant_id' => $tenantId, 'payroll_run_id' => $run->id, 'employee_id' => $data['employee_id']], ['currency' => strtoupper($data['currency']), 'gross_amount' => $gross, 'deduction_amount' => $deduction, 'employer_amount' => (float) ($data['employer_amount'] ?? 0), 'net_amount' => $gross - $deduction, 'status' => 'calculated']);
            $this->ensure('payroll_entry_items', ['tenant_id' => $tenantId, 'payroll_entry_id' => $entry->id, 'item_type' => 'gross'], ['amount' => $gross, 'currency' => strtoupper($data['currency']), 'calculation_snapshot' => json_encode(['source' => 'workflow'], JSON_THROW_ON_ERROR)]);
            if ($deduction > 0) $this->ensure('payroll_entry_items', ['tenant_id' => $tenantId, 'payroll_entry_id' => $entry->id, 'item_type' => 'deduction'], ['amount' => $deduction, 'currency' => strtoupper($data['currency']), 'calculation_snapshot' => json_encode(['source' => 'workflow'], JSON_THROW_ON_ERROR)]);
            return ['period' => $period, 'run' => $run, 'entry' => $entry];
        });
        return response()->json(['success' => true, 'message' => 'Payroll calculated.', 'data' => $result], 201);
    }

    public function payPayroll(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['payroll_run_id' => ['required', 'uuid'], 'employee_id' => ['required', 'uuid'], 'batch_number' => ['required', 'string', 'max:100'], 'transaction_reference' => ['required', 'string', 'max:160']]);
        $run = $this->tenantRecord('payroll_runs', $data['payroll_run_id'], $tenantId);
        $entry = DB::table('payroll_entries')->where('tenant_id', $tenantId)->where('payroll_run_id', $run->id)->where('employee_id', $data['employee_id'])->first();
        abort_if(!$entry, 422, 'No calculated payroll entry exists for this employee.');
        $result = DB::transaction(function () use ($data, $tenantId, $entry): array {
            $batch = $this->ensure('payroll_payment_batches', ['tenant_id' => $tenantId, 'payroll_run_id' => $data['payroll_run_id'], 'batch_number' => $data['batch_number']], ['status' => 'prepared', 'total_amount' => 0, 'currency' => $entry->currency]);
            $payment = $this->ensure('payroll_payments', ['tenant_id' => $tenantId, 'batch_id' => $batch->id, 'employee_id' => $data['employee_id']], ['transaction_reference' => $data['transaction_reference'], 'amount' => $entry->net_amount, 'currency' => $entry->currency, 'status' => 'confirmed', 'confirmed_at' => now()]);
            DB::table('payroll_payment_batches')->where('id', $batch->id)->update(['total_amount' => DB::table('payroll_payments')->where('tenant_id', $tenantId)->where('batch_id', $batch->id)->sum('amount'), 'status' => 'paid']);
            return ['batch' => DB::table('payroll_payment_batches')->where('id', $batch->id)->first(), 'payment' => $payment];
        });
        return response()->json(['success' => true, 'message' => 'Payroll payment recorded.', 'data' => $result], 201);
    }

    public function publishAnnouncement(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'branch_id' => ['nullable', 'uuid'],
            'announcement_type' => ['required', 'string', 'max:80'],
            'title' => ['required', 'string', 'max:240'],
            'body' => ['required', 'string', 'max:20000'],
            'audience_type' => ['sometimes', Rule::in(['tenant', 'branch', 'user'])],
            'audience_reference' => ['nullable', 'uuid'],
            'publish_now' => ['sometimes', 'boolean'],
        ]);
        if (!empty($data['branch_id'])) $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        if (($data['audience_type'] ?? 'tenant') === 'user') abort_if(empty($data['audience_reference']), 422, 'A user audience requires an audience reference.');
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $published = (bool) ($data['publish_now'] ?? true);
            $announcementId = $this->insert('announcements', ['tenant_id' => $tenantId, 'branch_id' => $data['branch_id'] ?? null, 'announcement_type' => $data['announcement_type'], 'status' => $published ? 'published' : 'draft', 'created_by' => $userId, 'published_at' => $published ? now() : null]);
            $versionId = $this->insert('announcement_versions', ['tenant_id' => $tenantId, 'announcement_id' => $announcementId, 'version' => 1, 'title' => $data['title'], 'body' => $data['body'], 'locale' => 'en']);
            $audienceType = $data['audience_type'] ?? 'tenant';
            $audienceId = $this->insert('announcement_audiences', ['tenant_id' => $tenantId, 'announcement_id' => $announcementId, 'audience_type' => $audienceType, 'audience_reference' => $data['audience_reference'] ?? null, 'configuration' => json_encode(['version_id' => $versionId], JSON_THROW_ON_ERROR)]);
            $recipientIds = [];
            $recipientUserIds = [];
            if ($published) {
                $recipientUsers = $audienceType === 'user'
                    ? collect([$data['audience_reference']])
                    : DB::table('tenant_memberships')->where('tenant_id', $tenantId)->where('status', 'active')->pluck('user_id');
                foreach ($recipientUsers->unique() as $recipientUserId) {
                    $recipient = $this->ensure('announcement_recipients', ['tenant_id' => $tenantId, 'announcement_id' => $announcementId, 'user_id' => $recipientUserId, 'occurrence_key' => $announcementId . ':v1'], ['status' => 'pending']);
                    $recipientIds[] = $recipient->id;
                    $recipientUserIds[] = $recipientUserId;
                }
                if ($recipientIds !== []) $this->insert('notifications', ['tenant_id' => $tenantId, 'source_event_id' => $announcementId, 'notification_type' => 'announcement', 'payload' => json_encode(['announcement_id' => $announcementId, 'recipient_ids' => $recipientIds, 'user_ids' => array_values(array_unique($recipientUserIds)), 'title' => $data['title']], JSON_THROW_ON_ERROR), 'status' => 'queued']);
            }
            return ['announcement' => DB::table('announcements')->where('id', $announcementId)->first(), 'version' => DB::table('announcement_versions')->where('id', $versionId)->first(), 'audience' => DB::table('announcement_audiences')->where('id', $audienceId)->first(), 'recipient_ids' => $recipientIds];
        });
        return response()->json(['success' => true, 'message' => 'Announcement published.', 'data' => $result], 201);
    }

    public function portalNotifications(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $userId = (string) $request->user()->getAuthIdentifier();
        $query = DB::table('notifications')->where('tenant_id', $tenantId);
        if (Schema::hasColumn('notifications', 'payload')) $query->where(function ($nested) use ($userId): void { $nested->whereRaw("payload->>'user_id' = ?", [$userId])->orWhereRaw("payload->>'user_id' IS NULL"); });
        $notifications = $query->orderByDesc('created_at')->paginate(min(max((int) $request->input('per_page', 25), 1), 100));
        return response()->json(['success' => true, 'data' => ['notifications' => $notifications]]);
    }

    public function sendMessage(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['recipient_user_id' => ['required', 'uuid'], 'body' => ['required', 'string', 'max:20000'], 'client_message_id' => ['required', 'string', 'max:160'], 'title' => ['nullable', 'string', 'max:240']]);
        $senderId = (string) $request->user()->getAuthIdentifier();
        abort_if(!DB::table('tenant_memberships')->where('tenant_id', $tenantId)->where('user_id', $data['recipient_user_id'])->where('status', 'active')->exists(), 422, 'The recipient is not an active member of this workspace.');
        $identity = implode(':', ['direct', ...collect([$senderId, $data['recipient_user_id']])->sort()->values()->all()]);
        $result = DB::transaction(function () use ($data, $tenantId, $senderId, $identity): array {
            $conversation = $this->ensure('conversations', ['tenant_id' => $tenantId, 'direct_identity' => $identity], ['branch_id' => null, 'conversation_type' => 'direct', 'title' => $data['title'] ?? null, 'status' => 'active', 'created_by' => $senderId]);
            $this->ensure('conversation_members', ['tenant_id' => $tenantId, 'conversation_id' => $conversation->id, 'user_id' => $senderId, 'status' => 'active'], ['role' => 'member', 'joined_at' => now(), 'left_at' => null]);
            $this->ensure('conversation_members', ['tenant_id' => $tenantId, 'conversation_id' => $conversation->id, 'user_id' => $data['recipient_user_id'], 'status' => 'active'], ['role' => 'member', 'joined_at' => now(), 'left_at' => null]);
            $existing = DB::table('messages')->where('tenant_id', $tenantId)->where('conversation_id', $conversation->id)->where('sender_id', $senderId)->where('client_message_id', $data['client_message_id'])->first();
            if ($existing) return ['conversation' => $conversation, 'message' => $existing, 'version' => DB::table('message_versions')->where('tenant_id', $tenantId)->where('message_id', $existing->id)->orderByDesc('version')->first()];
            $lastMessage = DB::table('messages')->where('tenant_id', $tenantId)->where('conversation_id', $conversation->id)->orderByDesc('sequence')->lockForUpdate()->first();
            $sequence = ((int) ($lastMessage->sequence ?? 0)) + 1;
            $messageId = $this->insert('messages', ['tenant_id' => $tenantId, 'conversation_id' => $conversation->id, 'sender_id' => $senderId, 'client_message_id' => $data['client_message_id'], 'sequence' => $sequence, 'current_version' => 1, 'status' => 'sent', 'sent_at' => now()]);
            $versionId = $this->insert('message_versions', ['tenant_id' => $tenantId, 'message_id' => $messageId, 'version' => 1, 'body' => $data['body'], 'edited_by' => $senderId]);
            return ['conversation' => $conversation, 'message' => DB::table('messages')->where('id', $messageId)->first(), 'version' => DB::table('message_versions')->where('id', $versionId)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Message sent.', 'data' => $result], 201);
    }

    public function conversationMessages(Request $request, string $conversation): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $userId = (string) $request->user()->getAuthIdentifier();
        abort_if(!DB::table('conversation_members')->where('tenant_id', $tenantId)->where('conversation_id', $conversation)->where('user_id', $userId)->where('status', 'active')->exists(), 404, 'Conversation not found.');
        $messages = DB::table('messages as m')->leftJoin('message_versions as mv', function ($join): void {
            $join->on('mv.message_id', '=', 'm.id')->whereRaw('mv.version = m.current_version');
        })->where('m.tenant_id', $tenantId)->where('m.conversation_id', $conversation)->orderBy('m.sequence')->get(['m.id', 'm.sender_id', 'm.sequence', 'm.status', 'm.sent_at', 'mv.body', 'mv.version']);
        $lastSequence = (int) ($messages->last()->sequence ?? 0);
        $cursor = $this->ensure('conversation_read_cursors', ['tenant_id' => $tenantId, 'conversation_id' => $conversation, 'user_id' => $userId], ['last_sequence' => $lastSequence, 'updated_at' => now()]);
        DB::table('conversation_read_cursors')->where('id', $cursor->id)->update(['last_sequence' => max((int) $cursor->last_sequence, $lastSequence), 'updated_at' => now()]);
        return response()->json(['success' => true, 'data' => ['messages' => $messages, 'last_sequence' => $lastSequence]]);
    }

    public function reportMessage(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['message_id' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:4000']]);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $message = DB::table('messages')->where('tenant_id', $tenantId)->where('id', $data['message_id'])->first();
            abort_if(!$message, 404, 'Message not found.');
            abort_if(!DB::table('conversation_members')->where('tenant_id', $tenantId)->where('conversation_id', $message->conversation_id)->where('user_id', $userId)->where('status', 'active')->exists(), 403, 'You cannot report a message outside your workspace conversation.');
            $version = DB::table('message_versions')->where('tenant_id', $tenantId)->where('message_id', $message->id)->where('version', $message->current_version)->first();
            $reportId = $this->insert('message_reports', ['tenant_id' => $tenantId, 'message_id' => $message->id, 'reported_by' => $userId, 'reason' => $data['reason'], 'status' => 'pending']);
            $case = $this->ensure('moderation_cases', ['tenant_id' => $tenantId, 'message_id' => $message->id, 'case_type' => 'message_report', 'status' => 'open'], ['conversation_id' => $message->conversation_id, 'assigned_to' => null, 'outcome' => null]);
            $evidenceId = $this->insert('moderation_evidence', ['tenant_id' => $tenantId, 'case_id' => $case->id, 'message_id' => $message->id, 'snapshot' => json_encode(['message' => $message, 'version' => $version, 'reason' => $data['reason']], JSON_THROW_ON_ERROR)]);
            return ['report' => DB::table('message_reports')->where('id', $reportId)->first(), 'case' => $case, 'evidence' => DB::table('moderation_evidence')->where('id', $evidenceId)->first()];
        });
        return response()->json(['success' => true, 'message' => 'Message report submitted for moderation.', 'data' => $result], 201);
    }

    public function createNotificationCampaign(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:180'],
            'channel' => ['required', Rule::in(['in_app', 'email', 'sms', 'push'])],
            'title' => ['required', 'string', 'max:240'],
            'body' => ['required', 'string', 'max:20000'],
            'user_ids' => ['required', 'array', 'min:1'],
            'user_ids.*' => ['uuid'],
        ]);
        $userId = (string) $request->user()->getAuthIdentifier();
        $result = DB::transaction(function () use ($data, $tenantId, $userId): array {
            $recipientIds = array_values(array_unique($data['user_ids']));
            $activeRecipients = DB::table('tenant_memberships')->where('tenant_id', $tenantId)->where('status', 'active')->whereIn('user_id', $recipientIds)->pluck('user_id')->map(fn ($id): string => (string) $id)->all();
            abort_if(count($activeRecipients) !== count($recipientIds), 422, 'Every campaign recipient must be an active workspace member.');
            $campaignId = $this->insert('notification_campaigns', ['tenant_id' => $tenantId, 'name' => $data['name'], 'channel' => $data['channel'], 'status' => 'queued', 'created_by' => $userId]);
            $notification = $this->ensure('notifications', ['tenant_id' => $tenantId, 'source_event_id' => $campaignId], ['notification_type' => 'campaign', 'payload' => json_encode(['campaign_id' => $campaignId, 'title' => $data['title'], 'body' => $data['body'], 'channel' => $data['channel']], JSON_THROW_ON_ERROR), 'status' => 'queued']);
            $campaignRecipients = [];
            $deliveries = [];
            foreach ($recipientIds as $recipientUserId) {
                $campaignRecipient = $this->ensure('campaign_recipients', ['tenant_id' => $tenantId, 'campaign_id' => $campaignId, 'user_id' => $recipientUserId], ['status' => 'pending']);
                $notificationRecipient = $this->ensure('notification_recipients', ['tenant_id' => $tenantId, 'notification_id' => $notification->id, 'user_id' => $recipientUserId], ['status' => 'pending']);
                $delivery = $this->ensure('notification_deliveries', ['tenant_id' => $tenantId, 'recipient_id' => $notificationRecipient->id, 'channel' => $data['channel']], ['provider' => null, 'state' => 'queued']);
                $campaignRecipients[] = $campaignRecipient;
                $deliveries[] = $delivery;
            }
            $outbox = $this->ensure('communication_event_outbox', ['tenant_id' => $tenantId, 'event_type' => 'notification.campaign.queued', 'aggregate_type' => 'notification_campaign', 'aggregate_id' => $campaignId], ['payload' => json_encode(['campaign_id' => $campaignId, 'notification_id' => $notification->id], JSON_THROW_ON_ERROR), 'status' => 'pending']);
            return ['campaign' => DB::table('notification_campaigns')->where('id', $campaignId)->first(), 'notification' => $notification, 'recipients' => $campaignRecipients, 'deliveries' => $deliveries, 'outbox' => $outbox];
        });
        return response()->json(['success' => true, 'message' => 'Notification campaign queued for delivery.', 'data' => $result], 201);
    }

    public function markNotificationRead(Request $request, string $notification): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $userId = (string) $request->user()->getAuthIdentifier();
        $query = DB::table('notifications')->where('tenant_id', $tenantId)->where('id', $notification);
        if (Schema::hasColumn('notifications', 'payload')) $query->where(function ($nested) use ($userId): void { $nested->whereRaw("payload->>'user_id' = ?", [$userId])->orWhereRaw("payload->>'user_id' IS NULL"); });
        abort_if(!$query->exists(), 404, 'Notification not found.');
        $query->update(['status' => 'read']);
        return response()->json(['success' => true, 'message' => 'Notification marked as read.']);
    }

    public function acknowledgeAnnouncement(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['recipient_id' => ['required', 'uuid']]);
        $recipient = DB::table('announcement_recipients')->where('tenant_id', $tenantId)->where('id', $data['recipient_id'])->where('user_id', $request->user()->getAuthIdentifier())->first();
        abort_if(!$recipient, 404, 'Announcement recipient record not found.');
        $acknowledgement = DB::transaction(function () use ($data, $tenantId, $recipient): object {
            $acknowledgement = $this->ensure('announcement_acknowledgements', ['tenant_id' => $tenantId, 'recipient_id' => $recipient->id], ['acknowledged_at' => now()]);
            DB::table('announcement_recipients')->where('id', $recipient->id)->update(['status' => 'acknowledged']);
            return $acknowledgement;
        });
        return response()->json(['success' => true, 'message' => 'Announcement acknowledged.', 'data' => ['acknowledgement' => $acknowledgement]], 201);
    }

    public function portalOverview(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['portal_type' => ['required', Rule::in(['student', 'teacher', 'guardian'])], 'branch_id' => ['nullable', 'uuid']]);
        if (!empty($data['branch_id'])) $this->tenantRecord('branches', $data['branch_id'], $tenantId);
        $userId = (string) $request->user()->getAuthIdentifier();
        $eventId = $this->insert('portal_access_events', ['tenant_id' => $tenantId, 'user_id' => $userId, 'portal_type' => $data['portal_type'], 'branch_id' => $data['branch_id'] ?? null, 'context' => json_encode(['source' => 'portal-overview'], JSON_THROW_ON_ERROR)]);
        $requests = DB::table('portal_service_requests')->where('tenant_id', $tenantId)->where('requester_id', $userId)->orderByDesc('created_at')->limit(10)->get();
        return response()->json(['success' => true, 'data' => ['portal_type' => $data['portal_type'], 'access_event_id' => $eventId, 'service_requests' => $requests, 'module_links' => match ($data['portal_type']) { 'student' => ['student-attendance', 'timetable', 'results', 'courses', 'assignments', 'outstanding-balances', 'notifications'], 'teacher' => ['student-attendance', 'timetable', 'assignments', 'courses', 'notifications'], default => ['student-attendance', 'results', 'outstanding-balances', 'notifications'] }]]);
    }

    public function createPortalServiceRequest(Request $request): JsonResponse
    {
        $tenantId = $this->tenant($request);
        $data = $request->validate(['portal_type' => ['required', Rule::in(['student', 'teacher', 'guardian'])], 'service_type' => ['required', 'string', 'max:80'], 'subject' => ['required', 'string', 'max:240'], 'description' => ['required', 'string', 'max:10000']]);
        $id = $this->insert('portal_service_requests', ['tenant_id' => $tenantId, 'requester_id' => $request->user()->getAuthIdentifier(), 'portal_type' => $data['portal_type'], 'service_type' => $data['service_type'], 'subject' => $data['subject'], 'description' => $data['description'], 'status' => 'submitted']);
        return response()->json(['success' => true, 'message' => 'Service request submitted.', 'data' => ['request' => DB::table('portal_service_requests')->where('id', $id)->first()]], 201);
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

    private function postRefundJournal(string $tenantId, string $refundId, float $amount, string $currency, string $userId): object
    {
        $book = $this->ensure('accounting_books', ['tenant_id' => $tenantId, 'code' => 'MAIN'], ['name' => 'Main accounting book', 'currency' => $currency, 'status' => 'active']);
        $assetType = $this->ensure('account_types', ['tenant_id' => $tenantId, 'code' => 'ASSET'], ['name' => 'Asset', 'normal_balance' => 'debit']);
        $yearCode = now()->format('Y');
        $fiscalYear = $this->ensure('fiscal_years', ['tenant_id' => $tenantId, 'book_id' => $book->id, 'code' => $yearCode], ['starts_on' => now()->startOfYear()->toDateString(), 'ends_on' => now()->endOfYear()->toDateString(), 'status' => 'open']);
        $period = $this->ensure('accounting_periods', ['tenant_id' => $tenantId, 'fiscal_year_id' => $fiscalYear->id, 'code' => now()->format('Y-m')], ['starts_on' => now()->startOfMonth()->toDateString(), 'ends_on' => now()->endOfMonth()->toDateString(), 'status' => 'open']);
        $cash = $this->ensure('chart_of_accounts', ['tenant_id' => $tenantId, 'book_id' => $book->id, 'code' => '1000'], ['account_type_id' => $assetType->id, 'name' => 'Cash', 'currency' => $currency, 'status' => 'active', 'is_postable' => true]);
        $receivable = $this->ensure('chart_of_accounts', ['tenant_id' => $tenantId, 'book_id' => $book->id, 'code' => '1100'], ['account_type_id' => $assetType->id, 'name' => 'Accounts receivable', 'currency' => $currency, 'status' => 'active', 'is_postable' => true]);
        $journal = $this->ensure('journal_entries', ['tenant_id' => $tenantId, 'source_type' => 'refund', 'source_id' => $refundId], ['book_id' => $book->id, 'period_id' => $period->id, 'journal_number' => 'REF-' . $refundId, 'business_date' => now()->toDateString(), 'currency' => $currency, 'status' => 'posted', 'total_debit' => $amount, 'total_credit' => $amount, 'posted_at' => now(), 'posted_by' => $userId]);
        $this->ensure('journal_entry_lines', ['tenant_id' => $tenantId, 'journal_id' => $journal->id, 'line_no' => 1], ['account_id' => $receivable->id, 'description' => 'Restore student receivable for refund', 'debit' => $amount, 'credit' => 0, 'currency' => $currency, 'dimensions' => json_encode([], JSON_THROW_ON_ERROR)]);
        $this->ensure('journal_entry_lines', ['tenant_id' => $tenantId, 'journal_id' => $journal->id, 'line_no' => 2], ['account_id' => $cash->id, 'description' => 'Refund confirmed payment', 'debit' => 0, 'credit' => $amount, 'currency' => $currency, 'dimensions' => json_encode([], JSON_THROW_ON_ERROR)]);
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
