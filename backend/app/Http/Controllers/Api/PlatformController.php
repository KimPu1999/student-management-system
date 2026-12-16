<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PlatformController
{
    public function overview(): JsonResponse
    {
        $count = static function (string $table): int {
            return Schema::hasTable($table) ? DB::table($table)->count() : 0;
        };

        return response()->json(['success' => true, 'data' => [
            'scope' => 'platform',
            'metrics' => [
                'tenants' => $count('tenants'),
                'active_tenants' => Schema::hasTable('tenants') ? DB::table('tenants')->where('status', 'active')->count() : 0,
                'users' => $count('users'),
                'students' => $count('students'),
                'teachers' => Schema::hasTable('employees') ? DB::table('employees')->where('employee_classification', 'teacher')->count() : 0,
                'branches' => $count('branches'),
            ],
            'recent_activity' => Schema::hasTable('audit_logs')
                ? DB::table('audit_logs')->orderByDesc('created_at')->limit(20)->get(['id', 'action', 'subject_type', 'created_at'])
                : collect(),
        ]]);
    }

    public function catalog(Request $request): JsonResponse
    {
        $groups = collect(config('modules.groups', []))->map(function (array $group): array {
            $group['items'] = collect($group['items'])->map(function (string $key): array {
                $definition = config("modules.modules.{$key}", ['title' => $key]);
                $table = $definition['table'] ?? null;
                $hasTable = (bool) ($table && Schema::hasTable($table));
                $columns = $hasTable ? $this->safeColumns($table, $definition['columns'] ?? []) : [];
                $unavailable = ($definition['availability'] ?? 'available') === 'unavailable';
                // Platform administration is not tenant-scoped. Do not use a
                // small allow-list here: it made every legitimate platform
                // module appear unavailable even when its contract existed.
                // Tenant-scoped records remain workspace-required and are
                // intentionally reported as such until a workspace is chosen.
                $platformTable = $hasTable && ($definition['global'] ?? false) === true;
                $platformSpecial = in_array($key, ['schools', 'tenants'], true);
                $available = !$unavailable && (
                    ($definition['kind'] ?? null) === 'dashboard'
                    || $platformSpecial
                    || $platformTable && $columns !== []
                );
                return [
                    'key' => $key,
                    'title' => $definition['title'] ?? $key,
                    'href' => ($definition['kind'] ?? null) === 'dashboard' ? '#' : "#module/{$key}",
                    'available' => $available,
                    'read_only' => true,
                    'can_manage' => false,
                    'unavailable_reason' => $unavailable
                        ? ($definition['unavailable_reason'] ?? 'This module is not configured.')
                        : (!$available
                            ? (($hasTable && !($definition['global'] ?? false))
                                ? 'Select a school workspace for this module.'
                                : 'The configured database contract is not available.')
                            : null),
                    'scope' => 'platform',
                ];
            })->values()->all();
            return $group;
        })->values()->all();

        return response()->json(['success' => true, 'data' => ['groups' => $groups, 'scope' => 'platform']]);
    }

    public function tenants(): JsonResponse
    {
        $rows = Schema::hasTable('tenants')
            ? DB::table('tenants')->orderBy('name')->paginate(25)
            : collect();
        return response()->json(['success' => true, 'data' => ['rows' => $rows]]);
    }

    public function showTenant(string $tenant): JsonResponse
    {
        $tenantRow = DB::table('tenants')->where('id', $tenant)->first();
        abort_if(!$tenantRow, 404, 'School workspace not found.');

        return response()->json(['success' => true, 'data' => [
            'tenant' => $tenantRow,
            'profile' => Schema::hasTable('tenant_profiles') ? DB::table('tenant_profiles')->where('tenant_id', $tenant)->first() : null,
            'branches' => Schema::hasTable('branches') ? DB::table('branches')->where('tenant_id', $tenant)->orderBy('name')->get() : collect(),
        ]]);
    }

    public function updateTenant(Request $request, string $tenant): JsonResponse
    {
        $tenantRow = DB::table('tenants')->where('id', $tenant)->first();
        abort_if(!$tenantRow, 404, 'School workspace not found.');
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'slug' => ['sometimes', 'required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('tenants', 'slug')->ignore($tenant, 'id')],
            'timezone' => ['sometimes', 'nullable', 'timezone'],
            'currency' => ['sometimes', 'nullable', 'string', 'size:3'],
            'school_type' => ['sometimes', 'nullable', 'string', 'max:80'],
            'country' => ['sometimes', 'nullable', 'string', 'max:100'],
            'legal_name' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);

        DB::transaction(function () use ($data, $tenant): void {
            $tenantValues = array_intersect_key($data, array_flip(['name', 'slug', 'timezone', 'currency']));
            if ($tenantValues !== []) {
                if (isset($tenantValues['currency'])) $tenantValues['currency'] = strtoupper($tenantValues['currency']);
                DB::table('tenants')->where('id', $tenant)->update(array_merge($tenantValues, ['updated_at' => now()]));
            }
            if (Schema::hasTable('tenant_profiles')) {
                $profileValues = array_intersect_key($data, array_flip(['school_type', 'country', 'legal_name']));
                if ($profileValues !== []) {
                    if (isset($data['name']) && !isset($profileValues['legal_name'])) $profileValues['legal_name'] = $data['name'];
                    $profileValues['updated_at'] = now();
                    DB::table('tenant_profiles')->upsert([array_merge(['tenant_id' => $tenant], $profileValues)], ['tenant_id'], array_values(array_diff(array_keys($profileValues), ['tenant_id'])));
                }
            }
        });

        return response()->json(['success' => true, 'message' => 'School workspace updated.', 'data' => ['tenant' => DB::table('tenants')->where('id', $tenant)->first()]]);
    }

    public function destroyTenant(string $tenant): JsonResponse
    {
        $tenantRow = DB::table('tenants')->where('id', $tenant)->first();
        abort_if(!$tenantRow, 404, 'School workspace not found.');
        $values = ['status' => 'archived', 'updated_at' => now()];
        if (Schema::hasColumn('tenants', 'lifecycle_status')) $values['lifecycle_status'] = 'archived';
        DB::table('tenants')->where('id', $tenant)->update($values);
        return response()->json(['success' => true, 'message' => 'School workspace archived.', 'data' => ['tenant_id' => $tenant, 'status' => 'archived']]);
    }

    public function moduleIndex(Request $request, string $module): JsonResponse
    {
        $definition = config("modules.modules.{$module}");
        abort_if(!is_array($definition) || ($definition['global'] ?? false) !== true, 404, 'This module requires a school workspace.');
        $table = (string) ($definition['table'] ?? '');
        abort_if($table === '' || !Schema::hasTable($table), 501, 'The platform module database contract is unavailable.');
        $columns = $this->safeColumns($table, $definition['columns'] ?? []);
        abort_if($columns === [], 501, 'The platform module has no readable columns.');
        $query = DB::table($table);
        foreach (($definition['where'] ?? []) as $column => $value) {
            if (Schema::hasColumn($table, $column)) $query->where($column, $value);
        }
        if ($request->filled('q')) {
            $like = '%' . trim((string) $request->string('q')) . '%';
            $searchColumns = array_values(array_filter($columns, fn (string $column): bool => $column !== 'id'));
            $query->where(function ($nested) use ($table, $searchColumns, $like): void {
                foreach ($searchColumns as $column) {
                    $wrapped = $nested->getGrammar()->wrap("{$table}.{$column}");
                    $nested->orWhereRaw("CAST({$wrapped} AS TEXT) ILIKE ?", [$like]);
                }
            });
        }
        $order = in_array((string) $request->input('sort'), $columns, true) ? (string) $request->input('sort') : ($columns[0] ?? 'id');
        $direction = strtolower((string) $request->input('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $rows = $query->select($columns)->orderBy($order, $direction)->paginate(min(max((int) $request->input('per_page', 25), 1), 100));
        return response()->json(['success' => true, 'data' => ['module' => $module, 'title' => $definition['title'] ?? $module, 'columns' => $columns, 'fields' => [], 'field_meta' => [], 'read_only' => true, 'rows' => $rows]]);
    }

    public function exportModule(Request $request, string $module): StreamedResponse|JsonResponse
    {
        $definition = config("modules.modules.{$module}");
        abort_if(!is_array($definition) || ($definition['global'] ?? false) !== true, 404, 'This module requires a school workspace.');
        $table = (string) ($definition['table'] ?? '');
        abort_if($table === '' || !Schema::hasTable($table), 501, 'The platform module database contract is unavailable.');
        $columns = $this->safeColumns($table, $definition['columns'] ?? []);
        abort_if($columns === [], 501, 'The platform module has no exportable columns.');
        $query = DB::table($table);
        return response()->streamDownload(function () use ($query, $columns): void {
            $handle = fopen('php://output', 'wb');
            fputcsv($handle, $columns);
            $query->select($columns)->chunk(500, function ($rows) use ($handle, $columns): void {
                foreach ($rows as $row) fputcsv($handle, array_map(fn (string $column): mixed => data_get($row, $column), $columns));
            });
            fclose($handle);
        }, str()->slug($definition['title'] ?? $module) . '-export.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function storeTenant(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'slug' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'timezone' => ['nullable', 'timezone'],
            'currency' => ['nullable', 'string', 'size:3'],
            'school_type' => ['nullable', 'string', 'max:80'],
            'country' => ['nullable', 'string', 'max:100'],
            'branch_name' => ['nullable', 'string', 'max:160'],
            'branch_code' => ['nullable', 'string', 'max:50'],
        ]);
        $slug = $data['slug'] ?? Str::slug($data['name']);
        $branchCode = $data['branch_code'] ?? 'MAIN';
        $userId = (string) $request->user()->getAuthIdentifier();
        $tenant = DB::transaction(function () use ($data, $slug, $branchCode, $userId): object {
            abort_if(DB::table('tenants')->where('slug', $slug)->exists(), 422, 'A workspace with this slug already exists.');
            $tenantId = (string) Str::uuid();
            DB::table('tenants')->insert(['id' => $tenantId, 'name' => $data['name'], 'slug' => $slug, 'status' => 'active', 'lifecycle_status' => 'active', 'timezone' => $data['timezone'] ?? config('app.timezone', 'Asia/Yangon'), 'currency' => strtoupper($data['currency'] ?? env('APP_CURRENCY', 'MMK')), 'created_at' => now(), 'updated_at' => now()]);
            if (Schema::hasTable('tenant_profiles')) {
                DB::table('tenant_profiles')->upsert([
                    ['tenant_id' => $tenantId, 'legal_name' => $data['name'], 'school_type' => $data['school_type'] ?? null, 'country' => $data['country'] ?? null, 'updated_at' => now()],
                ], ['tenant_id'], ['legal_name', 'school_type', 'country', 'updated_at']);
            }
            $branchId = (string) Str::uuid();
            DB::table('branches')->insert(['id' => $branchId, 'tenant_id' => $tenantId, 'name' => $data['branch_name'] ?? 'Main Branch', 'code' => $branchCode, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            DB::table('tenant_memberships')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'user_id' => $userId, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
            $roleId = (string) Str::uuid();
            DB::table('roles')->insert(['id' => $roleId, 'tenant_id' => $tenantId, 'name' => 'School Administrator', 'slug' => 'school-administrator', 'platform' => false, 'code' => 'SCHOOL_ADMINISTRATOR', 'description' => 'Administrator for one school workspace.', 'scope_type' => 'tenant', 'protected' => true, 'status' => 'active', 'created_by' => $userId]);
            $permissionIds = DB::table('permissions')->where('implemented', true)->where(function ($query): void { $query->where('module', '<>', 'platform')->orWhereRaw('? = ANY(allowed_scopes)', ['tenant']); })->pluck('id')->all();
            foreach ($permissionIds as $permissionId) DB::table('role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            DB::table('user_role_assignments')->insert(['user_id' => $userId, 'role_id' => $roleId, 'tenant_id' => $tenantId, 'branch_id' => $branchId, 'status' => 'active', 'assigned_by' => $userId]);
            return DB::table('tenants')->where('id', $tenantId)->first();
        });
        return response()->json(['success' => true, 'message' => 'School workspace created.', 'data' => ['tenant' => $tenant]], 201);
    }

    private function safeColumns(string $table, array $configured): array
    {
        return array_values(array_filter($configured, fn (string $column): bool => Schema::hasColumn($table, $column)));
    }
}
