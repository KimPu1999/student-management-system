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
        if (strlen($password) < 12) {
            $this->error('The password must be at least 12 characters.');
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
        $this->info("Authorized school workspace: {$tenant->name} ({$tenant->id})");
    }
    $this->info($isNew ? "Administrator created: {$email}" : "Administrator verified without changing the existing password: {$email}");
})->purpose('Create or verify an idempotent EDUCORE administrator account');
