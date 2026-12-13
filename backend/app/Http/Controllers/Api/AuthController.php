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

        $token = $user->createToken('educore-web')->plainTextToken;
        return response()->json(['success' => true, 'message' => 'Signed in successfully.', 'data' => ['user' => $user, 'token' => $token, 'token_type' => 'Bearer']]);
    }

    public function me(): JsonResponse { return response()->json(['success' => true, 'data' => ['user' => request()->user()]]); }

    public function logout(): JsonResponse
    {
        request()->user()?->currentAccessToken()?->delete();
        Auth::logout();
        return response()->json(['success' => true, 'message' => 'Signed out successfully.']);
    }
}
