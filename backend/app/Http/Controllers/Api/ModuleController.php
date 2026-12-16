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
            $group['items'] = collect($group['items'])->filter(fn (string $key): bool => $this->canView($key, $request))->map(function (string $key) use ($tenantId, $request): array {
                $definition = config("modules.modules.{$key}", ['title' => $key]);
                $table = $definition['table'] ?? null;
                $hasTable = (bool) ($table && Schema::hasTable($table));
                $columns = $hasTable ? $this->safeColumns($table, $definition['columns'] ?? []) : [];
                $fields = $hasTable ? $this->safeColumns($table, $definition['fields'] ?? []) : [];
                $hasTenantScope = $hasTable && (($definition['global'] ?? false) === true || Schema::hasColumn($table, 'tenant_id'));
                $canManage = $this->canManage($key, $request);
                $available = ($definition['availability'] ?? 'available') !== 'unavailable'
                    && (in_array(($definition['kind'] ?? null), ['dashboard', 'analytics'], true)
                    || ($hasTable && $columns !== [] && $hasTenantScope));
                $unavailableReason = $definition['unavailable_reason'] ?? null;
                if (!$unavailableReason && $hasTable && !$hasTenantScope && ($definition['kind'] ?? null) !== 'dashboard' && ($definition['kind'] ?? null) !== 'analytics') {
                    $unavailableReason = 'This module has no tenant-scoped persistence contract.';
                } elseif (!$unavailableReason && !$hasTable && $table) {
                    $unavailableReason = 'The configured database table is not available.';
                }

                return [
                    'key' => $key,
                    'title' => $definition['title'] ?? $key,
                    'href' => ($definition['kind'] ?? null) === 'dashboard' ? '#' : "#module/{$key}",
                    'available' => $available,
                    'read_only' => empty($fields) || !$canManage,
                    'can_manage' => $canManage,
                    'unavailable_reason' => $unavailableReason,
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
        if (($definition['availability'] ?? 'available') === 'unavailable') {
            return $this->unavailable($definition, (string) ($definition['table'] ?? ''), (string) ($definition['unavailable_reason'] ?? 'This module is not configured.'));
        }
        if (in_array(($definition['kind'] ?? null), ['dashboard', 'analytics'], true)) {
            return response()->json([
                'success' => true,
                'data' => [
                    'module' => $module,
                    'title' => $definition['title'],
                    'columns' => [],
                    'fields' => [],
                    'field_meta' => [],
                    'read_only' => true,
                    'rows' => ['data' => [], 'total' => 0, 'current_page' => 1, 'last_page' => 1],
                ],
            ]);
        }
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
        $fields = !empty($definition['fields']) ? $this->safeColumns($table, $definition['fields']) : [];
        $canManage = $this->canManage($module, $request);
        $searchColumns = array_values(array_filter($columns, fn (string $column): bool => !in_array($column, ['id', 'tenant_id'], true)));
        if ($request->filled('q') && $searchColumns) {
            $term = trim((string) $request->string('q'));
            $this->applySearch($query, $table, $searchColumns, $term);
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
                'fields' => $fields,
                'field_meta' => $this->fieldMetadata($table, $fields),
                'read_only' => empty($fields) || !$canManage,
                'can_manage' => $canManage,
                'rows' => $rows,
            ],
        ]);
    }

    public function export(Request $request, string $module): StreamedResponse|JsonResponse
    {
        $definition = $this->definition($module);
        if (($definition['availability'] ?? 'available') === 'unavailable') return $this->unavailable($definition, (string) ($definition['table'] ?? ''), (string) ($definition['unavailable_reason'] ?? 'This module is not configured.'));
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
            if ($searchColumns) $this->applySearch($query, $table, $searchColumns, $term);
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
        if (($definition['availability'] ?? 'available') === 'unavailable') return $this->unavailable($definition, (string) ($definition['table'] ?? ''), (string) ($definition['unavailable_reason'] ?? 'This module is not configured.'));
        $table = $this->table($definition);

        if (!Schema::hasTable($table)) {
            return $this->unavailable($definition, $table);
        }
        if (($definition['global'] ?? false) !== true && !Schema::hasColumn($table, 'tenant_id')) {
            return $this->unavailable($definition, $table, 'This module has no tenant-scoped persistence contract.');
        }
        $fields = !empty($definition['fields']) ? $this->safeColumns($table, $definition['fields']) : [];
        if (!$fields) {
            return response()->json(['success' => false, 'message' => 'This module is read-only.', 'code' => 'MODULE_READ_ONLY'], 409);
        }
        if ($missing = $this->missingRequiredColumns($table, $fields)) {
            return $this->incompleteContract($definition, $table, $missing);
        }

        $values = $request->only($fields);
        $request->validate($this->fieldRules($table, $fields, true));
        $values = $this->normalizeValues($values, $table, $fields);
        $this->scopeValues($values, $definition, $request);
        $this->timestamps($values, $table, true);

        $key = $definition['key'] ?? 'id';
        if ($table === 'tenant_profiles' && $key === 'tenant_id') {
            DB::table($table)->upsert([$values], [$key], array_values(array_diff(array_keys($values), [$key, 'created_at'])));
            $id = $values[$key];
        } elseif (Schema::hasColumn($table, 'id')) {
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
        if (($definition['availability'] ?? 'available') === 'unavailable') return $this->unavailable($definition, (string) ($definition['table'] ?? ''), (string) ($definition['unavailable_reason'] ?? 'This module is not configured.'));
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
        if (($definition['availability'] ?? 'available') === 'unavailable') return $this->unavailable($definition, (string) ($definition['table'] ?? ''), (string) ($definition['unavailable_reason'] ?? 'This module is not configured.'));
        $table = $this->table($definition);
        if (!Schema::hasTable($table)) {
            return $this->unavailable($definition, $table);
        }
        $fields = !empty($definition['fields']) ? $this->safeColumns($table, $definition['fields']) : [];
        if (!$fields) {
            return response()->json(['success' => false, 'message' => 'This module is read-only.', 'code' => 'MODULE_READ_ONLY'], 409);
        }

        $values = $request->only($fields);
        $request->validate($this->fieldRules($table, $fields, false));
        $values = $this->normalizeValues($values, $table, $fields);
        $this->enforceBranchScope($values, $definition, $request);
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
        if (($definition['availability'] ?? 'available') === 'unavailable') return $this->unavailable($definition, (string) ($definition['table'] ?? ''), (string) ($definition['unavailable_reason'] ?? 'This module is not configured.'));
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
        $columns = $this->columnDefinitions($table);
        foreach ($fields as $field) {
            $column = $columns[$field] ?? [];
            $type = (string) ($column['type_name'] ?? Schema::getColumnType($table, $field));
            $nullable = (bool) ($column['nullable'] ?? true);
            $required = $creating && !$nullable && ($column['default'] ?? null) === null && !($column['auto_increment'] ?? false) && empty($column['generation']);
            $presence = $required ? ['required'] : ($creating ? ($nullable ? ['nullable'] : []) : array_merge(['sometimes'], $nullable ? ['nullable'] : []));
            $rules[$field] = array_merge($presence, match ($type) {
                'boolean', 'bool' => ['boolean'],
                'integer', 'bigint', 'smallint', 'int2', 'int4', 'int8' => ['integer'],
                'decimal', 'double', 'float', 'numeric' => ['numeric'],
                'date' => ['date'],
                'datetime', 'datetimetz', 'timestamp', 'timestamptz' => ['date'],
                'json', 'jsonb' => [],
                'uuid' => ['uuid'],
                default => ['string', 'max:' . $this->stringLimit($column)],
            });
        }
        return $rules;
    }

    /** @return array<string, array<string, mixed>> */
    private function columnDefinitions(string $table): array
    {
        return collect(Schema::getColumns($table))->keyBy('name')->all();
    }

    private function stringLimit(array $column): int
    {
        $length = (int) ($column['length'] ?? 0);
        if ($length === 0 && preg_match('/\((\d+)\)/', (string) ($column['type'] ?? ''), $matches)) {
            $length = (int) $matches[1];
        }
        return $length > 0 ? min($length, 100000) : 100000;
    }

    /** @return array<int, array<string, mixed>> */
    private function fieldMetadata(string $table, array $fields): array
    {
        $columns = $this->columnDefinitions($table);

        return collect($fields)->map(function (string $field) use ($columns): array {
            $column = $columns[$field] ?? [];
            $typeName = strtolower((string) ($column['type_name'] ?? 'string'));
            $type = match (true) {
                in_array($typeName, ['bool', 'boolean'], true) => 'boolean',
                in_array($typeName, ['int2', 'int4', 'int8', 'integer', 'bigint', 'smallint'], true) => 'integer',
                in_array($typeName, ['decimal', 'double', 'float', 'numeric', 'real'], true) => 'number',
                in_array($typeName, ['date'], true) => 'date',
                in_array($typeName, ['datetime', 'datetimetz', 'timestamp', 'timestamptz'], true) => 'datetime',
                in_array($typeName, ['json', 'jsonb'], true) => 'json',
                in_array($typeName, ['uuid'], true) => 'uuid',
                default => 'string',
            };

            return [
                'name' => $field,
                'type' => $type,
                'required' => !($column['nullable'] ?? true) && ($column['default'] ?? null) === null && !($column['auto_increment'] ?? false) && empty($column['generation']),
                'nullable' => (bool) ($column['nullable'] ?? true),
                'max_length' => $type === 'string' ? $this->stringLimit($column) : null,
            ];
        })->values()->all();
    }

    /** @return array<int, string> */
    private function missingRequiredColumns(string $table, array $fields): array
    {
        $managed = ['id', 'tenant_id', 'created_by', 'updated_by', 'created_at', 'updated_at'];
        return collect($this->columnDefinitions($table))
            ->filter(function (array $column, string $name) use ($fields, $managed): bool {
                return !in_array($name, $fields, true)
                    && !in_array($name, $managed, true)
                    && !($column['nullable'] ?? true)
                    && ($column['default'] ?? null) === null
                    && !($column['auto_increment'] ?? false)
                    && empty($column['generation']);
            })
            ->keys()
            ->values()
            ->all();
    }

    private function incompleteContract(array $definition, string $table, array $missing): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => "{$definition['title']} cannot be written because its module contract omits required fields.",
            'code' => 'MODULE_CONTRACT_INCOMPLETE',
            'data' => ['table' => $table, 'missing_fields' => $missing],
        ], 501);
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
            if (($branchId = $request->attributes->get('branch_id')) && Schema::hasColumn($table, 'branch_id')) {
                $query->where("{$table}.branch_id", $branchId);
            }
            return;
        }

        abort(501, 'This module has no tenant-scoped persistence contract.');
    }

    private function scopeValues(array &$values, array $definition, Request $request): void
    {
        $table = $this->table($definition);
        $this->enforceBranchScope($values, $definition, $request);
        if (($definition['global'] ?? false) !== true && Schema::hasColumn($table, 'tenant_id')) {
            $values['tenant_id'] = $request->attributes->get('tenant_id');
        }
        if (Schema::hasColumn($table, 'created_by') && !array_key_exists('created_by', $values)) {
            $values['created_by'] = $request->user()->getAuthIdentifier();
        }
    }

    /**
     * A tenant membership does not by itself authorize a caller to write to
     * every branch. When a branch context is selected, the context wins and
     * a conflicting body value is rejected rather than silently reassigned.
     * Without a selected context, any supplied branch must still belong to
     * the resolved tenant.
     */
    private function enforceBranchScope(array &$values, array $definition, Request $request): void
    {
        $table = $this->table($definition);
        if (($definition['global'] ?? false) === true || !Schema::hasColumn($table, 'branch_id')) return;

        $tenantId = (string) $request->attributes->get('tenant_id');
        $selectedBranch = (string) ($request->attributes->get('branch_id') ?? '');
        $bodyHasBranch = array_key_exists('branch_id', $values);
        $bodyBranch = $bodyHasBranch && $values['branch_id'] !== null ? (string) $values['branch_id'] : '';

        if ($bodyBranch !== '') {
            $belongsToTenant = DB::table('branches')
                ->where('id', $bodyBranch)
                ->where('tenant_id', $tenantId)
                ->exists();
            if (!$belongsToTenant) {
                throw ValidationException::withMessages(['branch_id' => 'The selected branch is not part of this school workspace.']);
            }
        }

        if ($selectedBranch !== '') {
            if ($bodyBranch !== '' && $bodyBranch !== $selectedBranch) {
                throw ValidationException::withMessages(['branch_id' => 'The record branch conflicts with the selected branch workspace.']);
            }
            $values['branch_id'] = $selectedBranch;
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

    /**
     * Search all configured columns safely on PostgreSQL, including numeric,
     * date, UUID, and JSON columns. PostgreSQL does not allow ILIKE against
     * those native types without an explicit text cast.
     */
    private function applySearch($query, string $table, array $columns, string $term): void
    {
        $like = "%{$term}%";
        $query->where(function ($nested) use ($table, $columns, $like): void {
            foreach ($columns as $column) {
                $wrapped = $nested->getGrammar()->wrap("{$table}.{$column}");
                $nested->orWhereRaw("CAST({$wrapped} AS TEXT) ILIKE ?", [$like]);
            }
        });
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

    private function unavailable(array $definition, string $table, ?string $reason = null): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $reason ?: "{$definition['title']} is not available in this database contract.",
            'code' => $reason ? 'MODULE_PROVIDER_UNAVAILABLE' : 'MODULE_NOT_AVAILABLE',
            'data' => ['table' => $table, 'reason' => $reason],
        ], 501);
    }

    private function canView(string $module, Request $request): bool
    {
        return $this->hasPermission($module, 'view', $request)
            || $this->hasPermission($module, 'manage', $request)
            || $this->hasModuleAccess($module, $request);
    }

    private function canManage(string $module, Request $request): bool
    {
        return $this->hasPermission($module, 'manage', $request);
    }

    private function hasPermission(string $module, string $action, Request $request): bool
    {
        $tenantId = (string) $request->attributes->get('tenant_id');
        $userId = (string) $request->user()->getAuthIdentifier();
        if ($module === 'tenants' && $action === 'view' && DB::table('user_role_assignments')
            ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
            ->where('user_role_assignments.user_id', $userId)
            ->whereNull('user_role_assignments.tenant_id')
            ->where('user_role_assignments.status', 'active')
            ->where('roles.status', 'active')
            ->where(function ($query): void {
                $query->where('roles.platform', true)->orWhereIn('roles.slug', ['platform-super-admin', 'platform-super-administrator']);
            })->exists()) return true;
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
            ->where(function ($query) use ($module, $action): void {
                $query->where(function ($nested) use ($module, $action): void {
                    $nested->where('permissions.resource', $module)->where('permissions.action', $action);
                })->orWhere('permissions.name', $module . '.' . $action);
                if (in_array($module, ['schools', 'school-profile'], true)) {
                    $canonicalAction = $action === 'manage' ? 'update' : $action;
                    $query->orWhere(function ($nested) use ($canonicalAction): void {
                        $nested->where('permissions.module', 'school_management')
                            ->where('permissions.resource', 'profile')
                            ->where('permissions.action', $canonicalAction);
                    });
                }
                if ($action === 'manage') {
                    $query->orWhere(function ($nested) use ($module): void {
                        $nested->where(function ($permission) use ($module): void {
                            $permission->where('permissions.resource', $module)
                                ->orWhere('permissions.module', $module);
                        })->whereIn('permissions.action', ['manage', 'create', 'update']);
                    })->orWhere(function ($nested) use ($module): void {
                        $nested->where('permissions.name', $module . '.create')
                            ->orWhere('permissions.name', $module . '.update')
                            ->orWhere('permissions.name', $module . '.manage');
                    });
                }
                foreach ($this->permissionAliases($module) as $alias) {
                    $query->orWhere('permissions.name', $alias . '.' . $action);
                    if ($action === 'manage') {
                        $query->orWhere('permissions.name', $alias . '.create')
                            ->orWhere('permissions.name', $alias . '.update');
                    }
                }
            })->exists();
    }

    /** @return array<int, string> */
    private function permissionAliases(string $module): array
    {
        return match ($module) {
            'warehouses', 'products', 'product-categories', 'suppliers', 'stock-movements', 'purchase-orders', 'stock-reports' => ['inventory'],
            'asset-register', 'asset-categories', 'depreciation', 'asset-maintenance', 'asset-disposal' => ['assets'],
            'books', 'book-categories', 'authors', 'borrowing', 'returns', 'library-reports' => ['library'],
            'vehicles' => ['transport.fleet'],
            'drivers' => ['transport.drivers'],
            'routes' => ['transport.routes'],
            'transport-student-assignments' => ['transport.subscriptions'],
            'transport-fees' => ['transport.billing'],
            'hostel-buildings', 'rooms', 'beds', 'hostel-allocation', 'hostel-fees' => ['hostel'],
            'clinic-visits', 'student-health-profiles', 'medical-records', 'health-reports' => ['health'],
            'grades' => ['academics.grades'],
            'classes', 'sections' => ['academics.classes'],
            'subjects' => ['academics.subjects'],
            'curriculum' => ['academics.curricula'],
            'academic-years' => ['academics.years'],
            'academic-terms' => ['academics.periods'],
            'enrollment' => ['academics.enrollments'],
            'student-attendance' => ['attendance.student'],
            'teacher-attendance', 'staff-attendance' => ['attendance.employee'],
            'attendance-reports', 'attendance-reports-all' => ['attendance.reports'],
            'timetable', 'classroom-scheduling' => ['timetable'],
            'examinations', 'exam-schedule', 'marks-entry' => ['examinations'],
            'grading', 'gpa', 'cgpa', 'results', 'transcripts', 'certificates' => ['grading'],
            'courses' => ['lms.courses'],
            'modules' => ['lms.curriculum'],
            'lessons' => ['lms.lessons'],
            'learning-materials' => ['lms.media'],
            'learning-progress' => ['lms.progress'],
            'assignments', 'submissions', 'quizzes', 'question-banks' => ['assignments'],
            'applications', 'admission-review', 'admission-approval', 'admission-enrollment', 'student-transfers' => ['admissions'],
            'fee-structures', 'student-billing' => ['finance.fees'],
            'invoices' => ['finance.invoices'],
            'payments', 'receipts' => ['finance.cashier'],
            'discounts', 'refunds' => ['finance.adjustments'],
            'scholarships' => ['finance.scholarships'],
            'outstanding-balances' => ['finance.statements'],
            'chart-of-accounts' => ['accounting.chart'],
            'journal-entries' => ['accounting.journals'],
            'general-ledger', 'trial-balance', 'income-statement', 'balance-sheet', 'cash-flow' => ['accounting.reports'],
            'hr-employees', 'hr-departments' => ['hr.employees'],
            'payroll', 'salary-management' => ['hr.salary'],
            'leave-management' => ['leave'],
            'messages' => ['communication.conversations'],
            'notifications' => ['communication.notifications'],
            'announcements' => ['communication.announcements'],
            'support' => ['communication'],
            'website-pages', 'media-library', 'news', 'events', 'public-admissions', 'contact-messages' => ['website'],
            default => [],
        };
    }

    private function hasModuleAccess(string $module, Request $request): bool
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
            ->where('permissions.module', $module)
            ->where('permissions.resource', 'module')
            ->where('permissions.action', 'access')
            ->exists();
    }
}
