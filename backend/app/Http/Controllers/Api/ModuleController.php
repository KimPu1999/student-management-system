<?php

namespace App\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ModuleController
{
    public function catalog(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('tenant_id');
        $groups = collect(config('modules.groups', []))->map(function (array $group) use ($tenantId, $request): array {
            $group['items'] = collect($group['items'])->filter(fn (string $key): bool => $this->canView($key, $request))->map(function (string $key) use ($tenantId): array {
                $definition = config("modules.modules.{$key}", ['title' => $key]);
                $table = $definition['table'] ?? null;
                $hasTable = (bool) ($table && Schema::hasTable($table));
                $columns = $hasTable ? $this->safeColumns($table, $definition['columns'] ?? []) : [];
                $fields = $hasTable ? $this->safeColumns($table, $definition['fields'] ?? []) : [];
                $available = ($definition['kind'] ?? null) === 'dashboard'
                    || ($hasTable && $columns !== []);

                return [
                    'key' => $key,
                    'title' => $definition['title'] ?? $key,
                    'href' => "#module/{$key}",
                    'available' => $available,
                    'read_only' => empty($fields),
                    'scope' => $tenantId,
                ];
            })->values()->all();

            return $group;
        })->values()->all();

        return response()->json(['success' => true, 'data' => ['groups' => $groups]]);
    }

    public function index(Request $request, string $module): JsonResponse
    {
        $definition = $this->definition($module);
        $table = $this->table($definition);

        if (!Schema::hasTable($table)) {
            return $this->unavailable($definition, $table);
        }

        $query = DB::table($table);
        $this->scope($query, $definition, $request);
        $this->applyConfiguredFilters($query, $definition);

        $columns = $this->safeColumns($table, $definition['columns'] ?? []);
        if ($columns === []) {
            return $this->unavailable($definition, $table);
        }
        $searchColumns = array_values(array_filter($columns, fn (string $column): bool => !in_array($column, ['id', 'tenant_id'], true)));
        if ($request->filled('q') && $searchColumns) {
            $term = trim((string) $request->string('q'));
            $query->where(function ($nested) use ($searchColumns, $term): void {
                foreach ($searchColumns as $column) {
                    $nested->orWhere($column, 'ilike', "%{$term}%");
                }
            });
        }
        if ($request->filled('status') && in_array('status', $columns, true)) {
            $query->where('status', $request->string('status'));
        }

        $order = in_array((string) $request->input('sort'), $columns, true) ? (string) $request->input('sort') : (in_array('created_at', $columns, true) ? 'created_at' : ($columns[0] ?? 'id'));
        $direction = strtolower((string) $request->input('direction', 'desc')) === 'asc' ? 'asc' : 'desc';
        $rows = $query->select($columns)->orderBy($order, $direction)->paginate(min(max((int) $request->input('per_page', 25), 1), 100));

        return response()->json([
            'success' => true,
            'data' => [
                'module' => $module,
                'title' => $definition['title'],
                'columns' => $columns,
                'fields' => !empty($definition['fields']) ? $this->safeColumns($table, $definition['fields']) : [],
                'read_only' => empty($definition['fields']),
                'rows' => $rows,
            ],
        ]);
    }

    public function export(Request $request, string $module): StreamedResponse|JsonResponse
    {
        $definition = $this->definition($module);
        $table = $this->table($definition);
        if (!Schema::hasTable($table)) return $this->unavailable($definition, $table);
        $columns = $this->safeColumns($table, $definition['columns'] ?? []);
        if (!$columns) return response()->json(['success' => false, 'message' => 'This module has no exportable columns.', 'code' => 'MODULE_NOT_EXPORTABLE'], 409);
        $query = DB::table($table);
        $this->scope($query, $definition, $request);
        $this->applyConfiguredFilters($query, $definition);
        if ($request->filled('q')) {
            $searchColumns = array_values(array_filter($columns, fn (string $column): bool => !in_array($column, ['id', 'tenant_id'], true)));
            $term = trim((string) $request->string('q'));
            if ($searchColumns) $query->where(function ($nested) use ($searchColumns, $term): void { foreach ($searchColumns as $column) $nested->orWhere($column, 'ilike', "%{$term}%"); });
        }
        if ($request->filled('status') && in_array('status', $columns, true)) $query->where('status', $request->string('status'));
        $order = in_array('created_at', $columns, true) ? 'created_at' : ($columns[0] ?? 'id');
        $filename = str()->slug($definition['title']) . '-export.csv';
        return response()->streamDownload(function () use ($query, $columns, $order): void {
            $handle = fopen('php://output', 'wb');
            fputcsv($handle, $columns);
            $query->select($columns)->orderByDesc($order)->chunk(500, function ($rows) use ($handle, $columns): void { foreach ($rows as $row) fputcsv($handle, array_map(fn (string $column): mixed => data_get($row, $column), $columns)); });
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function store(Request $request, string $module): JsonResponse
    {
        $definition = $this->definition($module);
        $table = $this->table($definition);
        $fields = !empty($definition['fields']) ? $this->safeColumns($table, $definition['fields']) : [];

        if (!Schema::hasTable($table)) {
            return $this->unavailable($definition, $table);
        }
        if (!$fields) {
            return response()->json(['success' => false, 'message' => 'This module is read-only.', 'code' => 'MODULE_READ_ONLY'], 409);
        }

        $values = $request->only($fields);
        $request->validate($this->fieldRules($table, $fields, true));
        $values = $this->normalizeValues($values, $table, $fields);
        $this->scopeValues($values, $definition, $request);
        $this->timestamps($values, $table, true);

        $key = $definition['key'] ?? 'id';
        if (Schema::hasColumn($table, 'id')) {
            $id = DB::table($table)->insertGetId($values, 'id');
        } else {
            DB::table($table)->insert($values);
            $id = $values[$key] ?? $request->attributes->get('tenant_id');
        }

        return response()->json([
            'success' => true,
            'message' => "{$definition['title']} record created successfully.",
            'data' => ['record' => DB::table($table)->where($key, $id)->first()],
        ], 201);
    }

    public function show(Request $request, string $module, string $record): JsonResponse
    {
        $definition = $this->definition($module);
        $table = $this->table($definition);
        if (!Schema::hasTable($table)) {
            return $this->unavailable($definition, $table);
        }

        $query = DB::table($table);
        $this->scope($query, $definition, $request);
        $key = $definition['key'] ?? 'id';
        $record = $query->where($key, $record)->first();

        abort_if(!$record, 404, 'The requested record was not found.');

        return response()->json(['success' => true, 'data' => ['record' => $record]]);
    }

    public function update(Request $request, string $module, string $record): JsonResponse
    {
        $definition = $this->definition($module);
        $table = $this->table($definition);
        $fields = !empty($definition['fields']) ? $this->safeColumns($table, $definition['fields']) : [];
        if (!Schema::hasTable($table)) {
            return $this->unavailable($definition, $table);
        }
        if (!$fields) {
            return response()->json(['success' => false, 'message' => 'This module is read-only.', 'code' => 'MODULE_READ_ONLY'], 409);
        }

        $values = $request->only($fields);
        $request->validate($this->fieldRules($table, $fields, false));
        $values = $this->normalizeValues($values, $table, $fields);
        $query = DB::table($table);
        $this->scope($query, $definition, $request);
        $key = $definition['key'] ?? 'id';
        abort_if(!$query->where($key, $record)->exists(), 404, 'The requested record was not found.');
        $this->timestamps($values, $table, false);
        $query->where($key, $record)->update($values);

        return response()->json(['success' => true, 'message' => "{$definition['title']} record updated successfully.", 'data' => ['record' => $query->where($key, $record)->first()]]);
    }

    public function destroy(Request $request, string $module, string $record): JsonResponse
    {
        $definition = $this->definition($module);
        $table = $this->table($definition);
        if (!Schema::hasTable($table)) {
            return $this->unavailable($definition, $table);
        }

        $query = DB::table($table);
        $this->scope($query, $definition, $request);
        $key = $definition['key'] ?? 'id';
        abort_if(!$query->where($key, $record)->exists(), 404, 'The requested record was not found.');
        if (Schema::hasColumn($table, 'status')) {
            $values = ['status' => 'archived'];
            $this->timestamps($values, $table, false);
            $query->where($key, $record)->update($values);
            return response()->json(['success' => true, 'message' => "{$definition['title']} record archived successfully."]);
        }

        return response()->json(['success' => false, 'message' => 'This module does not support safe archival.', 'code' => 'ARCHIVE_REQUIRED'], 409);
    }

    private function definition(string $module): array
    {
        $definition = config("modules.modules.{$module}");
        abort_if(!is_array($definition), 404, 'The requested module is not registered.');
        return $definition;
    }

    private function table(array $definition): string
    {
        return (string) ($definition['table'] ?? '');
    }

    private function safeColumns(string $table, array $configured): array
    {
        $actual = Schema::getColumnListing($table);
        return array_values(array_intersect($configured, $actual));
    }

    private function fieldRules(string $table, array $fields, bool $creating): array
    {
        $rules = [];
        foreach ($fields as $field) {
            $type = Schema::getColumnType($table, $field);
            $rules[$field] = array_merge($creating ? ['nullable'] : ['sometimes', 'nullable'], match ($type) {
                'boolean' => ['boolean'],
                'integer', 'bigint', 'smallint' => ['integer'],
                'decimal', 'double', 'float', 'numeric' => ['numeric'],
                'date' => ['date'],
                'datetime', 'datetimetz', 'timestamp', 'timestamptz' => ['date'],
                'json', 'jsonb' => ['nullable'],
                'uuid' => ['uuid'],
                default => ['string', 'max:10000'],
            });
        }
        return $rules;
    }

    private function normalizeValues(array $values, string $table, array $fields): array
    {
        foreach ($fields as $field) {
            if (!array_key_exists($field, $values) || $values[$field] === null || !in_array(Schema::getColumnType($table, $field), ['json', 'jsonb'], true)) continue;
            if (!is_string($values[$field])) continue;
            try {
                $values[$field] = json_decode($values[$field], true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                throw ValidationException::withMessages([$field => 'The field must contain valid JSON.']);
            }
        }
        return $values;
    }

    private function scope($query, array $definition, Request $request): void
    {
        if (($definition['global'] ?? false) === true) {
            return;
        }

        $table = $this->table($definition);
        $tenantId = $request->attributes->get('tenant_id');
        if (Schema::hasColumn($table, 'tenant_id')) {
            $query->where("{$table}.tenant_id", $tenantId);
            return;
        }

        abort(501, 'This module has no tenant-scoped persistence contract.');
    }

    private function scopeValues(array &$values, array $definition, Request $request): void
    {
        $table = $this->table($definition);
        if (($definition['global'] ?? false) !== true && Schema::hasColumn($table, 'tenant_id')) {
            $values['tenant_id'] = $request->attributes->get('tenant_id');
        }
        if (Schema::hasColumn($table, 'created_by') && !array_key_exists('created_by', $values)) {
            $values['created_by'] = $request->user()->getAuthIdentifier();
        }
    }

    private function applyConfiguredFilters($query, array $definition): void
    {
        foreach (($definition['where'] ?? []) as $column => $value) {
            if (Schema::hasColumn($this->table($definition), $column)) {
                $query->where($column, $value);
            }
        }
    }

    private function timestamps(array &$values, string $table, bool $creating): void
    {
        $now = now();
        if (Schema::hasColumn($table, 'created_at') && $creating) {
            $values['created_at'] = $now;
        }
        if (Schema::hasColumn($table, 'updated_at')) {
            $values['updated_at'] = $now;
        }
    }

    private function unavailable(array $definition, string $table): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => "{$definition['title']} is not available in this database contract.",
            'code' => 'MODULE_NOT_AVAILABLE',
            'data' => ['table' => $table],
        ], 501);
    }

    private function canView(string $module, Request $request): bool
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()->getAuthIdentifier();
        $roles = DB::table('user_role_assignments')
            ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
            ->where('user_role_assignments.user_id', $userId)
            ->where('user_role_assignments.tenant_id', $tenantId)
            ->where('user_role_assignments.status', 'active')
            ->where('roles.status', 'active');
        if ((clone $roles)->whereIn('roles.slug', ['super-administrator', 'super_admin', 'owner'])->exists()) return true;
        return DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->join('user_role_assignments', 'user_role_assignments.role_id', '=', 'role_permissions.role_id')
            ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
            ->where('user_role_assignments.user_id', $userId)
            ->where('user_role_assignments.tenant_id', $tenantId)
            ->where('user_role_assignments.status', 'active')
            ->where('roles.status', 'active')
            ->where('permissions.implemented', true)
            ->where(function ($query) use ($module): void {
                $query->where(function ($nested) use ($module): void {
                    $nested->where('permissions.resource', $module)->where('permissions.action', 'view');
                })->orWhere('permissions.name', $module . '.view');
            })->exists();
    }
}
