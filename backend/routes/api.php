<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Middleware\ResolveTenant;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/auth/token', [AuthController::class, 'token'])->middleware('throttle:login');
    Route::middleware('auth:sanctum')->get('/auth/me', [AuthController::class, 'me']);
    Route::middleware('auth:sanctum')->post('/auth/logout', [AuthController::class, 'logout']);

    Route::middleware(['auth:sanctum', ResolveTenant::class])->group(function (): void {
        Route::get('/dashboard/overview', [DashboardController::class, 'overview']);
        Route::apiResource('students', StudentController::class)->except(['create', 'edit']);
    });

    Route::get('/health', fn () => response()->json([
        'success' => true,
        'message' => 'EDUCORE API is healthy.',
        'data' => ['service' => 'api', 'version' => 'v1'],
    ]));

    Route::get('/readiness', function () {
        try {
            DB::connection()->getPdo();
            return response()->json([
                'success' => true,
                'message' => 'Service dependencies are ready.',
                'data' => ['database' => 'ready', 'redis' => 'optional'],
            ]);
        } catch (Throwable $exception) {
            report($exception);
            return response()->json([
                'success' => false,
                'message' => 'Service dependencies are not ready.',
                'code' => 'NOT_READY',
                'data' => ['database' => 'unavailable', 'redis' => 'optional'],
            ], 503);
        }
    });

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

    Route::post('/public/contact', [PublicController::class, 'contact'])->middleware('throttle:public-contact');

    Route::middleware('auth:sanctum')->any('/{path}', fn () => response()->json([
        'success' => false,
        'message' => 'The requested API resource is not implemented in the restored core.',
        'code' => 'NOT_IMPLEMENTED',
    ], 501))->where('path', '.*');
});
