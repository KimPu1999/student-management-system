<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::middleware('auth:sanctum')->get('/auth/me', [AuthController::class, 'me']);
    Route::middleware('auth:sanctum')->post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/health', fn () => response()->json([
        'success' => true,
        'message' => 'EDUCORE API is healthy.',
        'data' => ['service' => 'api', 'version' => 'v1'],
    ]));

    Route::get('/config/public', fn () => response()->json([
        'success' => true,
        'message' => 'Public configuration loaded.',
        'data' => [
            'app_name' => config('app.name', 'EDUCORE'),
            'locales' => ['en', 'my'],
            'timezone' => config('app.timezone', 'Asia/Yangon'),
            'currency' => env('APP_CURRENCY', 'MMK'),
        ],
    ]));

    Route::middleware('auth:sanctum')->any('/{path}', fn () => response()->json([
        'success' => false,
        'message' => 'The requested API resource is not implemented in the restored core.',
        'code' => 'NOT_IMPLEMENTED',
    ], 501))->where('path', '.*');
});
