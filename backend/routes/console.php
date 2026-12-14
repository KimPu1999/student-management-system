<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

Artisan::command('educore:status', function (): void {
    $this->info('EDUCORE Laravel application bootstrap is loaded.');
})->purpose('Report EDUCORE backend bootstrap status');

Artisan::command('educore:admin {email?} {--name=} {--password=} {--school=}', function (): void {
    $email = strtolower(trim((string) ($this->argument('email') ?: $this->ask('Administrator email'))));
    $name = trim((string) ($this->option('name') ?: $this->ask('Administrator name', 'EDUCORE Administrator')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('A valid administrator email is required.');
        return;
    }

    $user = User::firstOrNew(['email' => $email]);
    $isNew = !$user->exists;
    $user->name = $name;
    $user->status = 'active';
    $user->email_verified_at ??= now();
    if ($isNew) {
        $password = (string) ($this->option('password') ?: $this->secret('Temporary password'));
        if (strlen($password) < 8 || strlen($password) > 12) {
            $this->error('The password must be between 8 and 12 characters.');
            return;
        }
        $user->password = Hash::make($password);
    }
    $user->save();
    if ($school = trim((string) $this->option('school'))) {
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
        $this->info("Authorized school workspace: {$tenant->name} ({$tenant->id})");
    }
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
