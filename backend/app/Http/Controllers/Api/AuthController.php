<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Throwable;

class AuthController
{
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->only('email', 'password');
        $webGuard = Auth::guard('web');
        if (!$webGuard->attempt($credentials, (bool) $request->boolean('remember'))) {
            $this->recordLoginAttempt($request, null, false);
            return response()->json(['success' => false, 'message' => 'The supplied credentials are invalid.', 'code' => 'INVALID_CREDENTIALS'], 422);
        }

        $user = $request->user();
        if ($user->status !== 'active') {
            $webGuard->logout();
            return response()->json(['success' => false, 'message' => 'This account is not active.', 'code' => 'ACCOUNT_NOT_ACTIVE'], 403);
        }
        if (!$user->email_verified_at) {
            $webGuard->logout();
            return response()->json(['success' => false, 'message' => 'Verify your email before signing in.', 'code' => 'EMAIL_NOT_VERIFIED'], 403);
        }

        if ($this->mfaEnabled($user->getAuthIdentifier())) {
            $challenge = $this->createMfaChallenge($user->getAuthIdentifier(), 'web');
            $webGuard->logout();
            return response()->json(['success' => false, 'message' => 'Multi-factor verification is required.', 'code' => 'MFA_REQUIRED', 'data' => ['challenge_id' => $challenge->id, 'flow' => 'web', 'expires_at' => $challenge->expires_at]], 202);
        }

        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();
        $this->recordLoginAttempt($request, $user->getAuthIdentifier(), true);
        return response()->json(['success' => true, 'message' => 'Signed in successfully.', 'data' => ['user' => $user]]);
    }

    public function token(LoginRequest $request): JsonResponse
    {
        $webGuard = Auth::guard('web');
        if (!$webGuard->attempt($request->only('email', 'password'))) {
            $this->recordLoginAttempt($request, null, false, 'mobile');
            return response()->json(['success' => false, 'message' => 'The supplied credentials are invalid.', 'code' => 'INVALID_CREDENTIALS'], 422);
        }
        $user = $request->user();
        if ($user->status !== 'active' || !$user->email_verified_at) {
            $webGuard->logout();
            return response()->json(['success' => false, 'message' => 'This account is not ready for mobile access.', 'code' => 'ACCOUNT_NOT_READY'], 403);
        }
        if ($this->mfaEnabled($user->getAuthIdentifier())) {
            $challenge = $this->createMfaChallenge($user->getAuthIdentifier(), 'mobile');
            $webGuard->logout();
            return response()->json(['success' => false, 'message' => 'Multi-factor verification is required.', 'code' => 'MFA_REQUIRED', 'data' => ['challenge_id' => $challenge->id, 'flow' => 'mobile', 'expires_at' => $challenge->expires_at]], 202);
        }
        $device = trim((string) $request->input('device_name', 'mobile-device'));
        $expiresAt = now()->addDays(max(1, (int) config('auth.token_ttl_days', 30)));
        $token = $user->createToken($device, ['*'], $expiresAt)->plainTextToken;
        $user->forceFill(['last_login_at' => now()])->save();
        $this->recordLoginAttempt($request, $user->getAuthIdentifier(), true, 'mobile');
        $webGuard->logout();
        return response()->json(['success' => true, 'message' => 'Mobile token issued.', 'data' => ['token' => $token, 'token_type' => 'Bearer', 'expires_at' => $expiresAt]]);
    }

    /**
     * Register an invited user without issuing a session before email
     * verification. Invitation tokens are stored only as SHA-256 digests and
     * are consumed atomically with the membership/role assignment.
     */
    public function register(\Illuminate\Http\Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8', 'max:12', 'confirmed'],
            'invitation_token' => ['nullable', 'string', 'size:64'],
        ]);
        $email = strtolower(trim($data['email']));
        abort_if(DB::table('users')->where('email', $email)->exists(), 422, 'An account already exists for this email address.');

        $invitation = null;
        $invitationHash = !empty($data['invitation_token']) ? hash('sha256', $data['invitation_token']) : null;
        if ($invitationHash !== null) {
            abort_unless(Schema::hasTable('user_invitations'), 422, 'This invitation is no longer available.');
        }

        $userId = (string) Str::uuid();
        DB::transaction(function () use ($data, $email, $invitationHash, &$invitation, $userId): void {
            if ($invitationHash !== null) {
                $invitation = DB::table('user_invitations')
                    ->where('token_hash', $invitationHash)
                    ->where('status', 'pending')
                    ->whereNull('accepted_at')
                    ->lockForUpdate()
                    ->first();
                abort_unless($invitation && now()->lessThanOrEqualTo($invitation->expires_at), 422, 'This invitation is invalid or expired.');
                abort_unless(strcasecmp((string) $invitation->email, $email) === 0, 422, 'This invitation belongs to a different email address.');
            }
            DB::table('users')->insert([
                'id' => $userId,
                'name' => $data['name'],
                'email' => $email,
                'password' => Hash::make($data['password']),
                'status' => 'pending_email_verification',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            if (!$invitation) return;
            DB::table('tenant_memberships')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $invitation->tenant_id,
                'user_id' => $userId,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            if ($invitation->role_id) {
                DB::table('user_role_assignments')->insert([
                    'user_id' => $userId,
                    'role_id' => $invitation->role_id,
                    'tenant_id' => $invitation->tenant_id,
                    'branch_id' => $invitation->branch_id,
                    'status' => 'active',
                    'assigned_by' => $invitation->created_by,
                ]);
            }
            DB::table('user_invitations')->where('id', $invitation->id)->update([
                'status' => 'accepted',
                'accepted_at' => now(),
                'updated_at' => now(),
            ]);
        });

        $user = \App\Models\User::query()->findOrFail($userId);
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);
        }

        return response()->json([
            'success' => true,
            'message' => 'Registration completed. Verify your email before signing in.',
            'data' => ['user' => $user, 'email_verification_required' => true],
        ], 201);
    }

    /** Store a self-registration request without granting tenant access. */
    public function registrationRequest(\Illuminate\Http\Request $request): JsonResponse
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8', 'max:12', 'confirmed'],
            'organization_name' => ['required', 'string', 'max:200'],
            'country' => ['required', 'string', 'max:100'],
            'contact_number' => ['nullable', 'string', 'max:40'],
            'terms_accepted' => ['accepted'],
            'privacy_acknowledged' => ['accepted'],
        ]);
        $email = strtolower(trim($data['email']));
        abort_if(DB::table('users')->where('email', $email)->exists(), 422, 'An account already exists for this email address.');
        abort_if(!Schema::hasTable('registration_requests'), 503, 'Registration requests are unavailable.');
        abort_if(
            DB::table('registration_requests')
                ->where('email', $email)
                ->where('status', 'pending_email_verification')
                ->exists(),
            422,
            'A registration request already exists for this email address.'
        );

        DB::table('registration_requests')->insert([
            'id' => (string) Str::uuid(),
            'full_name' => $data['full_name'],
            'email' => $email,
            'password_hash' => Hash::make($data['password']),
            'organization_name' => $data['organization_name'],
            'country' => $data['country'],
            'contact_number' => $data['contact_number'] ?? null,
            'terms_accepted_at' => now(),
            'privacy_acknowledged_at' => now(),
            'status' => 'pending_email_verification',
            'created_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Registration request received. EDUCORE will review the workspace details before access is provisioned.',
            'data' => ['email_verification_required' => true, 'workspace_access' => 'pending_review'],
        ], 202);
    }

    public function me(): JsonResponse
    {
        $user = request()->user();
        $platformRoles = DB::table('user_role_assignments')
            ->join('roles', 'roles.id', '=', 'user_role_assignments.role_id')
            ->where('user_role_assignments.user_id', $user->getAuthIdentifier())
            ->whereNull('user_role_assignments.tenant_id')
            ->where('user_role_assignments.status', 'active')
            ->where('roles.status', 'active')
            ->where(function ($query): void {
                $query->where('roles.platform', true)->orWhereIn('roles.slug', ['platform-super-admin', 'platform-super-administrator']);
            })
            ->pluck('roles.slug')->unique()->values();
        $membershipRows = \Illuminate\Support\Facades\DB::table('tenant_memberships')
            ->join('tenants', 'tenants.id', '=', 'tenant_memberships.tenant_id')
            ->leftJoin('user_role_assignments', function ($join): void {
                $join->on('user_role_assignments.tenant_id', '=', 'tenant_memberships.tenant_id')
                    ->on('user_role_assignments.user_id', '=', 'tenant_memberships.user_id')
                    ->where('user_role_assignments.status', '=', 'active');
            })
            ->leftJoin('roles', function ($join): void {
                $join->on('roles.id', '=', 'user_role_assignments.role_id')->where('roles.status', '=', 'active');
            })
            ->where('tenant_memberships.user_id', $user->getAuthIdentifier())
            ->where('tenant_memberships.status', 'active')
            ->orderBy('tenants.name')
            ->get(['tenants.id', 'tenants.name', 'tenants.slug', 'roles.slug as role_slug']);
        $memberships = $membershipRows->groupBy('id')->map(function ($rows): array {
            $membership = $rows->first();
            return ['id' => $membership->id, 'name' => $membership->name, 'slug' => $membership->slug, 'roles' => $rows->pluck('role_slug')->filter()->unique()->values()->all()];
        })->values();
        return response()->json(['success' => true, 'data' => ['user' => $user, 'memberships' => $memberships, 'platform_roles' => $platformRoles, 'is_platform_admin' => $platformRoles->isNotEmpty()]]);
    }

    public function logout(): JsonResponse
    {
        // Sanctum uses a TransientToken for stateful browser sessions. It is
        // not a database-backed token and therefore has no delete() method.
        // Revoke only persistent bearer tokens; the web guard logout below
        // invalidates the browser session.
        $accessToken = request()->user()?->currentAccessToken();
        if ($accessToken && method_exists($accessToken, 'delete')) {
            $accessToken->delete();
        }
        Auth::guard('web')->logout();
        return response()->json(['success' => true, 'message' => 'Signed out successfully.']);
    }

    public function profile(): JsonResponse
    {
        return response()->json(['success' => true, 'data' => ['user' => request()->user()]]);
    }

    public function updateProfile(\Illuminate\Http\Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate(['name' => ['required', 'string', 'max:160'], 'email' => ['required', 'email', 'max:190', 'unique:users,email,' . $user->getAuthIdentifier()]]);
        if (strcasecmp($user->email, $data['email']) !== 0) {
            $data['email_verified_at'] = null;
        }
        $user->forceFill($data)->save();
        return response()->json(['success' => true, 'message' => 'Profile updated.', 'data' => ['user' => $user->fresh()]]);
    }

    public function updatePassword(\Illuminate\Http\Request $request): JsonResponse
    {
        $data = $request->validate(['current_password' => ['required', 'string'], 'password' => ['required', 'string', 'min:8', 'max:12', 'confirmed']]);
        $user = $request->user();
        if (!Hash::check($data['current_password'], $user->password)) {
            return response()->json(['success' => false, 'message' => 'The current password is incorrect.', 'code' => 'CURRENT_PASSWORD_INVALID'], 422);
        }
        $user->forceFill(['password' => Hash::make($data['password']), 'password_changed_at' => now(), 'security_version' => DB::raw('security_version + 1')])->save();
        $user->tokens()->delete();
        return response()->json(['success' => true, 'message' => 'Password updated. All other sessions were revoked.']);
    }

    public function loginHistory(): JsonResponse
    {
        $user = request()->user();
        $history = Schema::hasTable('login_attempts')
            ? DB::table('login_attempts')->where('user_id', $user->getAuthIdentifier())->latest('created_at')->limit(25)->get(['id', 'channel', 'succeeded', 'ip_hash', 'user_agent', 'created_at'])
            : collect();
        return response()->json(['success' => true, 'data' => ['attempts' => $history]]);
    }

    public function sendEmailVerification(\Illuminate\Http\Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user->hasVerifiedEmail()) {
            return response()->json(['success' => true, 'message' => 'Email is already verified.']);
        }
        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);
            return response()->json(['success' => false, 'message' => 'Email delivery is not configured.', 'code' => 'EMAIL_DELIVERY_UNAVAILABLE'], 503);
        }
        return response()->json(['success' => true, 'message' => 'Verification instructions sent.'], 202);
    }

    public function verifyEmail(\Illuminate\Http\Request $request, string $id, string $hash): JsonResponse
    {
        $user = \App\Models\User::query()->findOrFail($id);
        abort_unless(hash_equals($hash, sha1($user->getEmailForVerification())), 403, 'The verification link is invalid.');
        if (!$user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            $user->forceFill(['status' => 'active'])->save();
            $this->recordSecurityEvent($user->getAuthIdentifier(), 'email_verified', 'success');
        }
        return response()->json(['success' => true, 'message' => 'Email verified successfully.']);
    }

    public function mfaSetup(\Illuminate\Http\Request $request): JsonResponse
    {
        $user = $request->user();
        $existing = DB::table('user_mfa_methods')->where('user_id', $user->getAuthIdentifier())->where('method', 'totp')->first();
        if ($existing?->confirmed_at) {
            return response()->json(['success' => false, 'message' => 'MFA is already enabled. Disable it before enrolling again.', 'code' => 'MFA_ALREADY_ENABLED'], 409);
        }
        $secret = $this->base32Encode(random_bytes(20));
        $recoveryCodes = collect(range(1, 10))->map(fn (): string => strtoupper(Str::random(4) . '-' . Str::random(4)))->all();
        DB::transaction(function () use ($user, $secret, $recoveryCodes): void {
            DB::table('user_mfa_methods')->updateOrInsert(
                ['user_id' => $user->getAuthIdentifier(), 'method' => 'totp'],
                ['id' => (string) Str::uuid(), 'encrypted_secret' => Crypt::encryptString($secret), 'confirmed_at' => null, 'created_at' => now()]
            );
            DB::table('user_recovery_codes')->where('user_id', $user->getAuthIdentifier())->delete();
            foreach ($recoveryCodes as $code) {
                DB::table('user_recovery_codes')->insert(['id' => (string) Str::uuid(), 'user_id' => $user->getAuthIdentifier(), 'code_hash' => Hash::make($code), 'created_at' => now()]);
            }
            DB::table('user_security_settings')->updateOrInsert(['user_id' => $user->getAuthIdentifier()], ['mfa_enabled' => false, 'mfa_required' => false, 'updated_at' => now()]);
        });
        $label = rawurlencode(config('app.name', 'EDUCORE') . ':' . $user->email);
        $issuer = rawurlencode(config('app.name', 'EDUCORE'));
        return response()->json(['success' => true, 'message' => 'MFA enrollment started. Confirm the code from your authenticator.', 'data' => ['secret' => $secret, 'otpauth_url' => "otpauth://totp/{$label}?secret={$secret}&issuer={$issuer}", 'recovery_codes' => $recoveryCodes]]);
    }

    public function mfaConfirm(\Illuminate\Http\Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'digits:6']]);
        $user = $request->user();
        $method = DB::table('user_mfa_methods')->where('user_id', $user->getAuthIdentifier())->where('method', 'totp')->first();
        if (!$method || !$this->verifyTotp(Crypt::decryptString($method->encrypted_secret), $data['code'])) {
            return response()->json(['success' => false, 'message' => 'The authenticator code is invalid.', 'code' => 'MFA_CODE_INVALID'], 422);
        }
        DB::transaction(function () use ($user, $method): void {
            DB::table('user_mfa_methods')->where('id', $method->id)->update(['confirmed_at' => now()]);
            DB::table('user_security_settings')->updateOrInsert(['user_id' => $user->getAuthIdentifier()], ['mfa_enabled' => true, 'mfa_required' => true, 'updated_at' => now()]);
        });
        $this->recordSecurityEvent($user->getAuthIdentifier(), 'mfa_enabled', 'success');
        return response()->json(['success' => true, 'message' => 'MFA enabled successfully.']);
    }

    public function mfaDisable(\Illuminate\Http\Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['nullable', 'digits:6'], 'recovery_code' => ['nullable', 'string', 'max:20']]);
        if (blank($data['code'] ?? null) && blank($data['recovery_code'] ?? null)) {
            return response()->json(['success' => false, 'message' => 'An authenticator or recovery code is required.', 'code' => 'MFA_CODE_REQUIRED'], 422);
        }
        $user = $request->user();
        if (!$this->verifyMfaCode($user->getAuthIdentifier(), $data['code'] ?? null, $data['recovery_code'] ?? null)) {
            return response()->json(['success' => false, 'message' => 'The MFA code is invalid.', 'code' => 'MFA_CODE_INVALID'], 422);
        }
        DB::table('user_mfa_methods')->where('user_id', $user->getAuthIdentifier())->delete();
        DB::table('user_recovery_codes')->where('user_id', $user->getAuthIdentifier())->delete();
        DB::table('user_security_settings')->updateOrInsert(['user_id' => $user->getAuthIdentifier()], ['mfa_enabled' => false, 'mfa_required' => false, 'updated_at' => now()]);
        $this->recordSecurityEvent($user->getAuthIdentifier(), 'mfa_disabled', 'success');
        return response()->json(['success' => true, 'message' => 'MFA disabled.']);
    }

    public function mfaVerify(\Illuminate\Http\Request $request): JsonResponse
    {
        $data = $request->validate(['challenge_id' => ['required', 'uuid'], 'code' => ['nullable', 'digits:6'], 'recovery_code' => ['nullable', 'string', 'max:20']]);
        $challenge = DB::table('mfa_challenges')->where('id', $data['challenge_id'])->whereNull('completed_at')->first();
        if (!$challenge || now()->greaterThan($challenge->expires_at) || $challenge->attempts >= 5) {
            return response()->json(['success' => false, 'message' => 'The MFA challenge is invalid or expired.', 'code' => 'MFA_CHALLENGE_INVALID'], 422);
        }
        if (!$this->verifyMfaCode($challenge->user_id, $data['code'] ?? null, $data['recovery_code'] ?? null)) {
            DB::table('mfa_challenges')->where('id', $challenge->id)->increment('attempts');
            return response()->json(['success' => false, 'message' => 'The MFA code is invalid.', 'code' => 'MFA_CODE_INVALID'], 422);
        }
        DB::table('mfa_challenges')->where('id', $challenge->id)->update(['completed_at' => now()]);
        $user = \App\Models\User::query()->findOrFail($challenge->user_id);
        $this->recordLoginAttempt($request, $user->getAuthIdentifier(), true, $challenge->flow);
        if ($challenge->flow === 'web') {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            return response()->json(['success' => true, 'message' => 'MFA verified.', 'data' => ['user' => $user]]);
        }
        $expiresAt = now()->addDays(max(1, (int) config('auth.token_ttl_days', 30)));
        $token = $user->createToken('mobile-device', ['*'], $expiresAt)->plainTextToken;
        return response()->json(['success' => true, 'message' => 'MFA verified.', 'data' => ['token' => $token, 'token_type' => 'Bearer', 'expires_at' => $expiresAt]]);
    }

    public function forgotPassword(\Illuminate\Http\Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:190']]);
        Password::sendResetLink($request->only('email'));
        return response()->json(['success' => true, 'message' => 'If that account exists, password reset instructions have been sent.'], 202);
    }

    public function resetPassword(\Illuminate\Http\Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8', 'max:12', 'confirmed'],
        ]);

        $status = Password::reset($request->only('email', 'password', 'password_confirmation', 'token'), function ($user, string $password): void {
            $user->forceFill(['password' => Hash::make($password), 'password_changed_at' => now(), 'security_version' => DB::raw('security_version + 1')])->save();
            if (Schema::hasTable('personal_access_tokens')) {
                $user->tokens()->delete();
            }
        });

        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['success' => false, 'message' => __($status), 'code' => 'PASSWORD_RESET_FAILED'], 422);
        }

        return response()->json(['success' => true, 'message' => 'Password reset successfully.']);
    }

    public function security(): JsonResponse
    {
        $user = request()->user();
        $mfa = Schema::hasTable('user_security_settings')
            ? DB::table('user_security_settings')->where('user_id', $user->getAuthIdentifier())->first()
            : null;

        return response()->json([
            'success' => true,
            'data' => [
                'email_verified' => (bool) $user->email_verified_at,
                'mfa_enabled' => (bool) ($mfa?->mfa_enabled ?? false),
                'mfa_required' => (bool) ($mfa?->mfa_required ?? false),
                'active_tokens' => Schema::hasTable('personal_access_tokens') ? $user->tokens()->count() : 0,
                'login_history_available' => Schema::hasTable('login_attempts'),
                'recovery_codes_remaining' => Schema::hasTable('user_recovery_codes') ? DB::table('user_recovery_codes')->where('user_id', $user->getAuthIdentifier())->whereNull('used_at')->count() : 0,
            ],
        ]);
    }

    public function sessions(): JsonResponse
    {
        $user = request()->user();
        $tokens = Schema::hasTable('personal_access_tokens')
            ? $user->tokens()->latest('last_used_at')->get(['id', 'name', 'last_used_at', 'created_at', 'expires_at'])
            : collect();
        return response()->json(['success' => true, 'data' => ['sessions' => $tokens]]);
    }

    public function revokeSession(string $token): JsonResponse
    {
        $deleted = request()->user()->tokens()->whereKey($token)->delete();
        return response()->json(['success' => true, 'message' => $deleted ? 'Session revoked.' : 'Session was already inactive.']);
    }

    private function recordLoginAttempt(\Illuminate\Http\Request $request, ?string $userId, bool $succeeded, string $channel = 'web'): void
    {
        if (!Schema::hasTable('login_attempts')) return;
        DB::table('login_attempts')->insert([
            'user_id' => $userId,
            'normalized_email' => strtolower((string) $request->input('email')),
            'channel' => $channel,
            'succeeded' => $succeeded,
            'ip_hash' => hash('sha256', (string) $request->ip()),
            'user_agent' => substr((string) $request->userAgent(), 0, 255),
            'created_at' => now(),
        ]);
    }

    private function mfaEnabled(string $userId): bool
    {
        return Schema::hasTable('user_security_settings') && (bool) DB::table('user_security_settings')->where('user_id', $userId)->value('mfa_enabled');
    }

    private function createMfaChallenge(string $userId, string $flow): object
    {
        $id = (string) Str::uuid();
        $expiresAt = now()->addMinutes(10);
        DB::table('mfa_challenges')->insert(['id' => $id, 'user_id' => $userId, 'flow' => $flow, 'attempts' => 0, 'expires_at' => $expiresAt, 'created_at' => now()]);
        return (object) ['id' => $id, 'expires_at' => $expiresAt];
    }

    private function verifyMfaCode(string $userId, ?string $code, ?string $recoveryCode): bool
    {
        $method = DB::table('user_mfa_methods')->where('user_id', $userId)->where('method', 'totp')->whereNotNull('confirmed_at')->first();
        if ($code && $method && $this->verifyTotp(Crypt::decryptString($method->encrypted_secret), $code)) return true;
        if ($recoveryCode && Schema::hasTable('user_recovery_codes')) {
            $candidate = DB::table('user_recovery_codes')->where('user_id', $userId)->whereNull('used_at')->get();
            foreach ($candidate as $stored) {
                if (Hash::check(strtoupper($recoveryCode), $stored->code_hash)) {
                    DB::table('user_recovery_codes')->where('id', $stored->id)->update(['used_at' => now()]);
                    return true;
                }
            }
        }
        return false;
    }

    private function verifyTotp(string $secret, string $code): bool
    {
        $counter = (int) floor(time() / 30);
        for ($offset = -1; $offset <= 1; $offset++) {
            $binary = pack('N*', 0) . pack('N*', $counter + $offset);
            $hash = hash_hmac('sha1', $binary, $this->base32Decode($secret), true);
            $index = ord($hash[19]) & 0x0f;
            $value = ((ord($hash[$index]) & 0x7f) << 24) | ((ord($hash[$index + 1]) & 0xff) << 16) | ((ord($hash[$index + 2]) & 0xff) << 8) | (ord($hash[$index + 3]) & 0xff);
            if (hash_equals(str_pad((string) ($value % 1000000), 6, '0', STR_PAD_LEFT), $code)) return true;
        }
        return false;
    }

    private function base32Encode(string $data): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (unpack('C*', $data) as $byte) $bits .= str_pad(decbin($byte), 8, '0', STR_PAD_LEFT);
        $encoded = '';
        foreach (str_split($bits, 5) as $chunk) $encoded .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
        return $encoded;
    }

    private function base32Decode(string $encoded): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $bits = '';
        foreach (str_split(strtoupper($encoded)) as $character) $bits .= str_pad(decbin(strpos($alphabet, $character)), 5, '0', STR_PAD_LEFT);
        $bytes = '';
        foreach (str_split($bits, 8) as $chunk) if (strlen($chunk) === 8) $bytes .= chr(bindec($chunk));
        return $bytes;
    }

    private function recordSecurityEvent(string $userId, string $event, string $outcome): void
    {
        if (!Schema::hasTable('security_events')) return;
        DB::table('security_events')->insert(['id' => (string) Str::uuid(), 'user_id' => $userId, 'event' => $event, 'outcome' => $outcome, 'metadata' => json_encode([]), 'created_at' => now()]);
    }
}
