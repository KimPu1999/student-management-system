<?php

namespace App\Http\Controllers\Api;

use App\Http\Requests\LoginRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class AuthController
{
    public function login(LoginRequest $request): JsonResponse
    {
        $credentials = $request->only('email', 'password');
        if (!Auth::attempt($credentials, (bool) $request->boolean('remember'))) {
            return response()->json(['success' => false, 'message' => 'The supplied credentials are invalid.', 'code' => 'INVALID_CREDENTIALS'], 422);
        }

        $user = $request->user();
        if ($user->status !== 'active') {
            Auth::logout();
            return response()->json(['success' => false, 'message' => 'This account is not active.', 'code' => 'ACCOUNT_NOT_ACTIVE'], 403);
        }
        if (!$user->email_verified_at) {
            Auth::logout();
            return response()->json(['success' => false, 'message' => 'Verify your email before signing in.', 'code' => 'EMAIL_NOT_VERIFIED'], 403);
        }

        $request->session()->regenerate();
        return response()->json(['success' => true, 'message' => 'Signed in successfully.', 'data' => ['user' => $user]]);
    }

    public function token(LoginRequest $request): JsonResponse
    {
        if (!Auth::attempt($request->only('email', 'password'))) {
            return response()->json(['success' => false, 'message' => 'The supplied credentials are invalid.', 'code' => 'INVALID_CREDENTIALS'], 422);
        }
        $user = $request->user();
        if ($user->status !== 'active' || !$user->email_verified_at) {
            Auth::logout();
            return response()->json(['success' => false, 'message' => 'This account is not ready for mobile access.', 'code' => 'ACCOUNT_NOT_READY'], 403);
        }
        $device = trim((string) $request->input('device_name', 'mobile-device'));
        $token = $user->createToken($device)->plainTextToken;
        Auth::logout();
        return response()->json(['success' => true, 'message' => 'Mobile token issued.', 'data' => ['token' => $token, 'token_type' => 'Bearer']]);
    }

    public function me(): JsonResponse
    {
        $user = request()->user();
        $memberships = \Illuminate\Support\Facades\DB::table('tenant_memberships')
            ->join('tenants', 'tenants.id', '=', 'tenant_memberships.tenant_id')
            ->where('tenant_memberships.user_id', $user->getAuthIdentifier())
            ->where('tenant_memberships.status', 'active')
            ->orderBy('tenants.name')
            ->get(['tenants.id', 'tenants.name', 'tenants.slug']);
        return response()->json(['success' => true, 'data' => ['user' => $user, 'memberships' => $memberships]]);
    }

    public function logout(): JsonResponse
    {
        request()->user()?->currentAccessToken()?->delete();
        Auth::logout();
        return response()->json(['success' => true, 'message' => 'Signed out successfully.']);
    }
}
