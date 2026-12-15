<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

Artisan::command('educore:status', function (): void {
    $this->info('EDUCORE Laravel application bootstrap is loaded.');
})->purpose('Report EDUCORE backend bootstrap status');

Artisan::command('educore:admin {email?} {--name=} {--password=} {--school=}', function (): void {
    $email = strtolower(trim((string) ($this->argument('email') ?: $this->ask('Administrator email'))));
    $name = trim((string) ($this->option('name') ?: $this->ask('Administrator name', 'EDUCORE Administrator')));
    $school = trim((string) ($this->option('school') ?: $this->ask('School/workspace name')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('A valid administrator email is required.');
        return;
    }
    if ($school === '') {
        $this->error('A school/workspace name is required for an authorized administrator.');
        return;
    }

    $user = User::firstOrNew(['email' => $email]);
    $isNew = !$user->exists;
    $user->name = $name;
    $user->status = 'active';
    $user->email_verified_at ??= now();
    if ($isNew) {
        $password = (string) ($this->option('password') ?: $this->secret('Administrator password'));
        if (!$this->option('password')) {
            $confirmation = (string) $this->secret('Confirm administrator password');
            if (!hash_equals($password, $confirmation)) {
                $this->error('The password confirmation does not match.');
                return;
            }
        }
        if (strlen($password) < 8 || strlen($password) > 12) {
            $this->error('The password must be between 8 and 12 characters.');
            return;
        }
        $user->password = Hash::make($password);
    }
    $user->save();
    $tenant = Tenant::firstOrCreate(
        ['slug' => Str::slug($school)],
        ['name' => $school, 'status' => 'active', 'timezone' => config('app.timezone', 'Asia/Yangon'), 'currency' => env('APP_CURRENCY', 'MMK')],
    );
    $membership = DB::table('tenant_memberships')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
    if ($membership) {
        DB::table('tenant_memberships')->where('id', $membership->id)->update(['status' => 'active', 'updated_at' => now()]);
    } else {
        DB::table('tenant_memberships')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'user_id' => $user->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
    }
    $role = DB::table('roles')->where('tenant_id', $tenant->id)->where('slug', 'super-administrator')->first();
    if (!$role) {
        $roleId = (string) Str::uuid();
        DB::table('roles')->insert(['id' => $roleId, 'tenant_id' => $tenant->id, 'name' => 'Super Administrator', 'slug' => 'super-administrator', 'code' => 'SUPER_ADMINISTRATOR', 'description' => 'Full administrative access for the school workspace.', 'scope_type' => 'tenant', 'protected' => true, 'status' => 'active', 'created_by' => $user->id]);
        $role = DB::table('roles')->where('id', $roleId)->first();
    }
    $assignment = DB::table('user_role_assignments')->where('user_id', $user->id)->where('role_id', $role->id)->where('tenant_id', $tenant->id)->first();
    if (!$assignment) {
        DB::table('user_role_assignments')->insert(['user_id' => $user->id, 'role_id' => $role->id, 'tenant_id' => $tenant->id, 'status' => 'active', 'assigned_by' => $user->id]);
    } else {
        DB::table('user_role_assignments')->where('user_id', $user->id)->where('role_id', $role->id)->where('tenant_id', $tenant->id)->update(['status' => 'active', 'revoked_at' => null]);
    }
    if (Schema::hasTable('audit_logs')) {
        DB::table('audit_logs')->insert(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'action' => $isNew ? 'admin_account_created' : 'admin_account_verified', 'subject_type' => User::class, 'subject_id' => $user->id, 'metadata' => json_encode(['source' => 'educore:admin:create']), 'created_at' => now()]);
    }
    $this->info("Authorized school workspace: {$tenant->name} ({$tenant->id})");
    $this->info($isNew ? "Administrator created: {$email}" : "Administrator verified without changing the existing password: {$email}");
})->purpose('Create or verify an idempotent EDUCORE administrator account');

Artisan::command('educore:admin:create {email?} {--name=} {--password=} {--school=}', function (): void {
    $arguments = [];
    if ($email = $this->argument('email')) $arguments['email'] = $email;
    foreach (['name', 'password', 'school'] as $option) {
        if (($value = $this->option($option)) !== null && $value !== '') $arguments['--' . $option] = $value;
    }
    $this->call('educore:admin', $arguments);
})->purpose('Create or verify an idempotent EDUCORE administrator account (alias)');

Artisan::command('educore:admin:reset-password {email?}', function (): void {
    $email = strtolower(trim((string) ($this->argument('email') ?: $this->ask('Administrator email'))));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('A valid administrator email is required.');
        return;
    }

    $user = User::query()->where('email', $email)->first();
    if (!$user) {
        $this->error('No account exists for that email address.');
        return;
    }
    $authorized = DB::table('user_role_assignments')
        ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
        ->where('user_role_assignments.user_id', $user->id)
        ->where('user_role_assignments.status', 'active')
        ->where('roles.status', 'active')
        ->whereIn('roles.slug', ['super-administrator', 'platform-super-admin', 'platform-super-administrator'])
        ->exists();
    if (!$authorized) {
        $this->error('The account is not an authorized administrator.');
        return;
    }

    $password = (string) $this->secret('New administrator password');
    $confirmation = (string) $this->secret('Confirm new administrator password');
    if (!hash_equals($password, $confirmation)) {
        $this->error('The password confirmation does not match.');
        return;
    }
    if (strlen($password) < 8 || strlen($password) > 12) {
        $this->error('The password must be between 8 and 12 characters.');
        return;
    }

    $user->forceFill(['password' => Hash::make($password), 'password_changed_at' => now(), 'security_version' => DB::raw('security_version + 1')])->save();
    $user->tokens()->delete();
    DB::table('sessions')->where('user_id', $user->id)->delete();
    if (Schema::hasTable('audit_logs')) {
        DB::table('audit_logs')->insert(['user_id' => $user->id, 'action' => 'admin_password_reset', 'subject_type' => User::class, 'subject_id' => $user->id, 'metadata' => json_encode(['source' => 'educore:admin:reset-password']), 'created_at' => now()]);
    }
    $this->info("Administrator password reset successfully: {$email}");
})->purpose('Reset an authorized administrator password without exposing it');

Artisan::command('educore:auth:check', function (): void {
    $this->info('EDUCORE authentication diagnostics');
    $this->line('Environment: ' . app()->environment());
    $this->line('Database: ' . DB::connection()->getDatabaseName());
    $this->line('Database user: ' . (string) DB::selectOne('select current_user')->current_user);
    $this->line('Database connectivity: ' . (DB::connection()->getPdo() ? 'ready' : 'unavailable'));
    $this->line('Auth guard: ' . (string) config('auth.defaults.guard'));
    $this->line('Auth provider: ' . (string) config('auth.guards.web.provider'));
    $this->line('Session driver: ' . (string) config('session.driver'));
    $this->line('Sanctum stateful domains: configured');
    $this->line('Logging channel: ' . (string) config('logging.default'));
    $this->line('Users table: ' . (Schema::hasTable('users') ? 'available' : 'missing'));
    $this->line('Registered users: ' . (string) DB::table('users')->count());
    $adminCount = DB::table('user_role_assignments')->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')->where('user_role_assignments.status', 'active')->where('roles.status', 'active')->whereIn('roles.slug', ['super-administrator', 'platform-super-admin', 'platform-super-administrator'])->distinct('user_role_assignments.user_id')->count('user_role_assignments.user_id');
    $this->line('Authorized administrators: ' . (string) $adminCount);
    $routes = collect(app('router')->getRoutes());
    $loginRoute = $routes->contains(fn ($route): bool => $route->uri() === 'api/v1/auth/login' && in_array('POST', $route->methods(), true));
    $registrationRoute = $routes->contains(fn ($route): bool => $route->uri() === 'api/v1/auth/registration-requests' && in_array('POST', $route->methods(), true));
    $this->line('Login route: ' . ($loginRoute ? 'available' : 'missing'));
    $this->line('Registration route: ' . ($registrationRoute ? 'available' : 'missing'));
})->purpose('Safely diagnose EDUCORE authentication and database configuration');

Artisan::command('educore:workspace:check {email?}', function (): void {
    $this->info('EDUCORE workspace diagnostics');
    $this->line('Database: ' . DB::connection()->getDatabaseName());
    $this->line('Database user: ' . (string) DB::selectOne('select current_user')->current_user);
    foreach (['tenants', 'tenant_profiles', 'branches', 'users', 'roles', 'permissions', 'tenant_memberships', 'user_role_assignments'] as $table) {
        $this->line($table . ': ' . (Schema::hasTable($table) ? (string) DB::table($table)->count() : 'table missing'));
    }
    $moduleDefinitions = config('modules.modules', []);
    $available = 0; $unavailable = 0; $missing = [];
    foreach ($moduleDefinitions as $key => $definition) {
        if (($definition['availability'] ?? 'available') === 'unavailable') { $unavailable++; continue; }
        $table = $definition['table'] ?? null;
        if (($definition['kind'] ?? null) !== null) { $available++; continue; }
        if ($table && Schema::hasTable($table)) $available++; else { $missing[] = $key; $unavailable++; }
    }
    $this->line("Module registry: {$available} available, {$unavailable} unavailable");
    if ($missing) $this->line('Missing module tables: ' . implode(', ', $missing));
    $email = strtolower(trim((string) ($this->argument('email') ?: '')));
    if ($email !== '') {
        $user = DB::table('users')->where('email', $email)->first();
        if (!$user) { $this->warn('Account not found: ' . $email); return; }
        $platformRoles = DB::table('user_role_assignments')->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')->where('user_role_assignments.user_id', $user->id)->whereNull('user_role_assignments.tenant_id')->where('user_role_assignments.status', 'active')->pluck('roles.slug')->all();
        $memberships = DB::table('tenant_memberships')->join('tenants', 'tenants.id', '=', 'tenant_memberships.tenant_id')->where('tenant_memberships.user_id', $user->id)->where('tenant_memberships.status', 'active')->get(['tenants.id', 'tenants.name', 'tenants.slug']);
        $this->line('Account: ' . $user->email . ' (' . $user->status . ')');
        $this->line('Platform roles: ' . ($platformRoles ? implode(', ', $platformRoles) : 'none'));
        $this->line('Authorized workspaces: ' . ($memberships->isEmpty() ? 'none' : $memberships->map(fn ($row): string => $row->name . ' [' . $row->slug . ']')->implode(', ')));
    }
})->purpose('Diagnose database, RBAC, workspaces, and module availability without changing data');

Artisan::command('educore:setup-local {email?} {--name=} {--password=} {--school=} {--school-code=} {--branch=} {--branch-code=} {--no-school}', function (): void {
    if (!in_array(app()->environment(), ['local', 'development', 'testing'], true)) {
        $this->error('educore:setup-local is allowed only in local, development, or testing environments.');
        return;
    }
    if (DB::connection()->getDatabaseName() !== (string) env('DB_DATABASE', 'educore')) {
        $this->error('The configured database does not match DB_DATABASE; refusing local setup.');
        return;
    }
    $email = strtolower(trim((string) ($this->argument('email') ?: $this->ask('Administrator email'))));
    $name = trim((string) ($this->option('name') ?: $this->ask('Administrator name', 'EDUCORE Platform Administrator')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $this->error('A valid administrator email is required.'); return; }
    $user = User::firstOrNew(['email' => $email]);
    $isNew = !$user->exists;
    if ($isNew) {
        $password = (string) ($this->option('password') ?: $this->secret('Administrator password'));
        if (!$this->option('password') && !hash_equals($password, (string) $this->secret('Confirm administrator password'))) { $this->error('Password confirmation does not match.'); return; }
        if (strlen($password) < 8 || strlen($password) > 12) { $this->error('The password must be between 8 and 12 characters.'); return; }
        $user->password = Hash::make($password);
    }
    $school = trim((string) ($this->option('school') ?: ''));
    if (!$school && !$this->option('no-school') && $this->confirm('Create a development school workspace now?', true)) $school = trim((string) $this->ask('School/workspace name', 'EDUCORE Development School'));
    $schoolCode = strtoupper(trim((string) ($this->option('school-code') ?: '')));
    $branchName = trim((string) ($this->option('branch') ?: 'Main Branch'));
    $branchCode = strtoupper(trim((string) ($this->option('branch-code') ?: 'MAIN')));
    DB::transaction(function () use (&$user, $name, $isNew, $school, $schoolCode, $branchName, $branchCode): void {
        $user->name = $name; $user->status = 'active'; $user->email_verified_at ??= now(); $user->save();
        $platformRole = DB::table('roles')->whereNull('tenant_id')->where('slug', 'platform-super-admin')->first();
        if (!$platformRole) {
            $platformRoleId = (string) Str::uuid();
            DB::table('roles')->insert(['id' => $platformRoleId, 'tenant_id' => null, 'name' => 'Platform Super Admin', 'slug' => 'platform-super-admin', 'platform' => true, 'code' => 'PLATFORM_SUPER_ADMIN', 'description' => 'Explicit local platform administration role.', 'scope_type' => 'platform', 'protected' => true, 'status' => 'active', 'created_by' => $user->id]);
            $platformRole = DB::table('roles')->where('id', $platformRoleId)->first();
        }
        $assignment = DB::table('user_role_assignments')->where('user_id', $user->id)->where('role_id', $platformRole->id)->whereNull('tenant_id')->first();
        if (!$assignment) DB::table('user_role_assignments')->insert(['user_id' => $user->id, 'role_id' => $platformRole->id, 'tenant_id' => null, 'branch_id' => null, 'status' => 'active', 'assigned_by' => $user->id]);
        else DB::table('user_role_assignments')->where('user_id', $user->id)->where('role_id', $platformRole->id)->whereNull('tenant_id')->update(['status' => 'active', 'revoked_at' => null]);
        $platformPermissionIds = DB::table('permissions')->where('implemented', true)->where(function ($query): void { $query->where('module', 'platform')->orWhereRaw('? = ANY(allowed_scopes)', ['platform']); })->pluck('id')->all();
        foreach ($platformPermissionIds as $permissionId) DB::table('role_permissions')->insertOrIgnore(['role_id' => $platformRole->id, 'permission_id' => $permissionId]);
        if ($school === '') return;
        $slug = Str::slug($school); $tenant = DB::table('tenants')->where('slug', $slug)->first();
        if (!$tenant) { $tenantId = (string) Str::uuid(); DB::table('tenants')->insert(['id' => $tenantId, 'name' => $school, 'slug' => $slug, 'status' => 'active', 'lifecycle_status' => 'active', 'timezone' => config('app.timezone', 'Asia/Yangon'), 'currency' => env('APP_CURRENCY', 'MMK'), 'school_identifier' => $schoolCode ?: strtoupper(Str::substr(Str::replace('-', '', $slug), 0, 12)), 'created_at' => now(), 'updated_at' => now()]); $tenant = DB::table('tenants')->where('id', $tenantId)->first(); }
        if (Schema::hasTable('tenant_profiles') && !DB::table('tenant_profiles')->where('tenant_id', $tenant->id)->exists()) DB::table('tenant_profiles')->insert(['tenant_id' => $tenant->id, 'legal_name' => $school, 'updated_at' => now()]);
        $branch = DB::table('branches')->where('tenant_id', $tenant->id)->where('code', $branchCode)->first();
        if (!$branch) { $branchId = (string) Str::uuid(); DB::table('branches')->insert(['id' => $branchId, 'tenant_id' => $tenant->id, 'name' => $branchName, 'code' => $branchCode, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]); $branch = DB::table('branches')->where('id', $branchId)->first(); }
        $membership = DB::table('tenant_memberships')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
        if (!$membership) DB::table('tenant_memberships')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'user_id' => $user->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]); else DB::table('tenant_memberships')->where('id', $membership->id)->update(['status' => 'active', 'updated_at' => now()]);
        $schoolRole = DB::table('roles')->where('tenant_id', $tenant->id)->where('slug', 'school-administrator')->first();
        if (!$schoolRole) { $roleId = (string) Str::uuid(); DB::table('roles')->insert(['id' => $roleId, 'tenant_id' => $tenant->id, 'name' => 'School Administrator', 'slug' => 'school-administrator', 'platform' => false, 'code' => 'SCHOOL_ADMINISTRATOR', 'description' => 'Administrator for one school workspace.', 'scope_type' => 'tenant', 'protected' => true, 'status' => 'active', 'created_by' => $user->id]); $schoolRole = DB::table('roles')->where('id', $roleId)->first(); }
        $schoolPermissionIds = DB::table('permissions')->where('implemented', true)->where(function ($query): void { $query->where('module', '<>', 'platform')->orWhereRaw('? = ANY(allowed_scopes)', ['tenant']); })->pluck('id')->all();
        foreach ($schoolPermissionIds as $permissionId) DB::table('role_permissions')->insertOrIgnore(['role_id' => $schoolRole->id, 'permission_id' => $permissionId]);
        $schoolAssignment = DB::table('user_role_assignments')->where('user_id', $user->id)->where('role_id', $schoolRole->id)->where('tenant_id', $tenant->id)->first();
        if (!$schoolAssignment) DB::table('user_role_assignments')->insert(['user_id' => $user->id, 'role_id' => $schoolRole->id, 'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'status' => 'active', 'assigned_by' => $user->id]); else DB::table('user_role_assignments')->where('user_id', $user->id)->where('role_id', $schoolRole->id)->where('tenant_id', $tenant->id)->update(['status' => 'active', 'branch_id' => $branch->id, 'revoked_at' => null]);
        if (Schema::hasTable('audit_logs')) DB::table('audit_logs')->insert(['tenant_id' => $tenant->id, 'user_id' => $user->id, 'action' => $isNew ? 'local_platform_admin_created' : 'local_platform_admin_verified', 'subject_type' => User::class, 'subject_id' => $user->id, 'metadata' => json_encode(['source' => 'educore:setup-local']), 'created_at' => now()]);
    });
    $this->info($isNew
        ? 'Local EDUCORE setup completed idempotently. A new administrator password was set from the secure command input.'
        : 'Local EDUCORE setup completed idempotently. Existing password was preserved.');
    $this->call('educore:workspace:check', ['email' => $email]);
})->purpose('Safely provision an authorized local platform administrator and optional development school');

Artisan::command('educore:admin:assign-role {email} {role} {--school=}', function (): void {
    if (!in_array(app()->environment(), ['local', 'development', 'testing'], true)) { $this->error('Role assignment is allowed only in local, development, or testing environments.'); return; }
    $email = strtolower(trim((string) $this->argument('email'))); $roleSlug = strtolower(trim((string) $this->argument('role'))); $schoolSlug = trim((string) ($this->option('school') ?: ''));
    $allowed = ['platform-super-admin', 'school-administrator', 'branch-administrator', 'principal', 'academic-manager', 'teacher', 'accountant', 'hr-manager', 'librarian', 'transport-manager', 'hostel-manager', 'nurse', 'employee', 'student', 'guardian'];
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !in_array($roleSlug, $allowed, true)) { $this->error('Provide a valid email and an approved role slug.'); return; }
    $user = DB::table('users')->where('email', $email)->first();
    if (!$user) { $this->error('No existing account was found; this command never creates accounts.'); return; }
    $platform = $roleSlug === 'platform-super-admin';
    if ($platform && $schoolSlug !== '') { $this->error('A platform role cannot be scoped to a school.'); return; }
    if (!$platform && $schoolSlug === '') { $this->error('A school slug is required for a tenant-scoped role.'); return; }
    DB::transaction(function () use ($user, $roleSlug, $schoolSlug, $platform): void {
        $tenant = $schoolSlug !== '' ? DB::table('tenants')->where('slug', $schoolSlug)->first() : null;
        if (!$platform && !$tenant) abort(422, 'The requested school workspace does not exist.');
        if (!$platform) {
            $membership = DB::table('tenant_memberships')->where('tenant_id', $tenant->id)->where('user_id', $user->id)->first();
            if ($membership) DB::table('tenant_memberships')->where('id', $membership->id)->update(['status' => 'active', 'updated_at' => now()]);
            else DB::table('tenant_memberships')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $tenant->id, 'user_id' => $user->id, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
        }
        $role = DB::table('roles')->where('slug', $roleSlug)->when($platform, fn ($query) => $query->whereNull('tenant_id'), fn ($query) => $query->where('tenant_id', $tenant->id))->where('status', 'active')->first();
        if (!$role) abort(422, 'The requested role is not provisioned for this scope.');
        $query = DB::table('user_role_assignments')->where('user_id', $user->id)->where('role_id', $role->id);
        $platform ? $query->whereNull('tenant_id') : $query->where('tenant_id', $tenant->id);
        $assignment = $query->first();
        if ($assignment) DB::table('user_role_assignments')->where('user_id', $user->id)->where('role_id', $role->id)->when($platform, fn ($q) => $q->whereNull('tenant_id'), fn ($q) => $q->where('tenant_id', $tenant->id))->update(['status' => 'active', 'revoked_at' => null, 'assigned_by' => $user->id]);
        else DB::table('user_role_assignments')->insert(['user_id' => $user->id, 'role_id' => $role->id, 'tenant_id' => $platform ? null : $tenant->id, 'branch_id' => null, 'status' => 'active', 'assigned_by' => $user->id]);
        if (Schema::hasTable('audit_logs')) DB::table('audit_logs')->insert(['tenant_id' => $platform ? null : $tenant->id, 'user_id' => $user->id, 'action' => 'admin_role_assigned', 'subject_type' => User::class, 'subject_id' => $user->id, 'metadata' => json_encode(['role' => $roleSlug, 'scope' => $platform ? 'platform' : $schoolSlug]), 'created_at' => now()]);
    });
    $this->info("Role {$roleSlug} assigned to {$email} without changing the password.");
})->purpose('Explicitly assign an existing account an approved platform or school role');
