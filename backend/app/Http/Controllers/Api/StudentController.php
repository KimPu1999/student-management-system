<?php

namespace App\Http\Controllers\Api;

use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class StudentController
{
    public function index(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');
        $query = Student::query()->where('tenant_id', $tenantId)->with('branch:id,name,code');
        if ($branchId = $request->attributes->get('branch_id')) $query->where('branch_id', $branchId);

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function (Builder $builder) use ($search): void {
                $builder->where('full_name', 'ilike', "%{$search}%")
                    ->orWhere('student_identifier', 'ilike', "%{$search}%");
            });
        }
        if ($status = $request->query('status')) $query->where('status', $status);

        $students = $query->orderBy('full_name')->paginate(min((int) $request->query('per_page', 25), 100));
        return response()->json(['success' => true, 'data' => $students]);
    }

    public function store(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');
        $branchScope = $request->attributes->get('branch_id');
        $validated = $request->validate([
            'branch_id' => ['required', 'uuid', Rule::exists('branches', 'id')->where(function ($query) use ($tenantId, $branchScope): void { $query->where('tenant_id', $tenantId); if ($branchScope) $query->where('id', $branchScope); })],
            'student_identifier' => ['required', 'string', 'max:40', Rule::unique('students', 'student_identifier')->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            'full_name' => ['required', 'string', 'max:200'],
            'myanmar_name' => ['nullable', 'string', 'max:200'],
            'preferred_name' => ['nullable', 'string', 'max:160'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'admission_date' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'graduated', 'transferred'])],
        ]);
        $student = Student::create([...$validated, 'tenant_id' => $tenantId, ...($branchScope ? ['branch_id' => $branchScope] : [])]);
        return response()->json(['success' => true, 'message' => 'Student created successfully.', 'data' => ['student' => $student->load('branch:id,name,code')]], 201);
    }

    public function show(Request $request, string $student): JsonResponse
    {
        $record = $this->find($request, $student);
        return response()->json(['success' => true, 'data' => ['student' => $record->load('branch:id,name,code')]]);
    }

    public function update(Request $request, string $student): JsonResponse
    {
        $record = $this->find($request, $student);
        $tenantId = $request->attributes->get('tenant_id');
        $branchScope = $request->attributes->get('branch_id');
        $validated = $request->validate([
            'branch_id' => ['sometimes', 'uuid', Rule::exists('branches', 'id')->where(function ($query) use ($tenantId, $branchScope): void { $query->where('tenant_id', $tenantId); if ($branchScope) $query->where('id', $branchScope); })],
            'student_identifier' => ['sometimes', 'string', 'max:40', Rule::unique('students', 'student_identifier')->ignore($record->id)->where(fn ($query) => $query->where('tenant_id', $tenantId))],
            'full_name' => ['sometimes', 'string', 'max:200'],
            'myanmar_name' => ['nullable', 'string', 'max:200'],
            'preferred_name' => ['nullable', 'string', 'max:160'],
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'admission_date' => ['nullable', 'date'],
            'status' => ['sometimes', Rule::in(['active', 'inactive', 'graduated', 'transferred'])],
        ]);
        if ($branchScope) $validated['branch_id'] = $branchScope;
        $record->fill($validated)->save();
        return response()->json(['success' => true, 'message' => 'Student updated successfully.', 'data' => ['student' => $record->fresh()->load('branch:id,name,code')]]);
    }

    public function destroy(Request $request, string $student): JsonResponse
    {
        $record = $this->find($request, $student);
        DB::transaction(function () use ($record, $request): void {
            DB::table('student_status_histories')->insert([
                'id' => (string) str()->uuid(),
                'student_id' => $record->id,
                'tenant_id' => $request->attributes->get('tenant_id'),
                'from_status' => $record->status,
                'to_status' => 'inactive',
                'reason' => 'Archived by authorized administrator',
                'actor_id' => $request->user()->getAuthIdentifier(),
                'created_at' => now(),
            ]);
            $record->update(['status' => 'inactive']);
        });
        return response()->json(['success' => true, 'message' => 'Student archived successfully.']);
    }

    private function find(Request $request, string $id): Student
    {
        $query = Student::query()->where('tenant_id', $request->attributes->get('tenant_id'));
        if ($branchId = $request->attributes->get('branch_id')) $query->where('branch_id', $branchId);
        return $query->findOrFail($id);
    }
}
