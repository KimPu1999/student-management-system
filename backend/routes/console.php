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
