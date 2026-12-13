<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\Api\ModuleController;
use App\Http\Controllers\Api\WorkflowController;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\AuthorizeTenantAction;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/auth/token', [AuthController::class, 'token'])->middleware('throttle:login');
    Route::post('/auth/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:login');
    Route::post('/auth/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:login');
    Route::middleware('auth:sanctum')->get('/auth/me', [AuthController::class, 'me']);
    Route::middleware('auth:sanctum')->get('/auth/profile', [AuthController::class, 'profile']);
    Route::middleware('auth:sanctum')->patch('/auth/profile', [AuthController::class, 'updateProfile']);
    Route::middleware('auth:sanctum')->post('/auth/password', [AuthController::class, 'updatePassword']);
    Route::middleware('auth:sanctum')->get('/auth/security', [AuthController::class, 'security']);
    Route::middleware('auth:sanctum')->get('/auth/login-history', [AuthController::class, 'loginHistory']);
    Route::middleware('auth:sanctum')->post('/auth/email/verification-notification', [AuthController::class, 'sendEmailVerification']);
    Route::get('/auth/email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])->middleware('signed')->name('verification.verify');
    Route::middleware('auth:sanctum')->get('/auth/sessions', [AuthController::class, 'sessions']);
    Route::middleware('auth:sanctum')->delete('/auth/sessions/{token}', [AuthController::class, 'revokeSession']);
    Route::middleware('auth:sanctum')->post('/auth/logout', [AuthController::class, 'logout']);
    Route::middleware('auth:sanctum')->post('/auth/mfa/setup', [AuthController::class, 'mfaSetup']);
    Route::middleware('auth:sanctum')->post('/auth/mfa/confirm', [AuthController::class, 'mfaConfirm']);
    Route::middleware('auth:sanctum')->post('/auth/mfa/disable', [AuthController::class, 'mfaDisable']);
    Route::post('/auth/mfa/verify', [AuthController::class, 'mfaVerify'])->middleware('throttle:login');

    Route::middleware(['auth:sanctum', ResolveTenant::class, AuthorizeTenantAction::class])->group(function (): void {
        Route::get('/dashboard/overview', [DashboardController::class, 'overview']);
        Route::get('/modules', [ModuleController::class, 'catalog']);
        Route::get('/modules/{module}', [ModuleController::class, 'index'])->where('module', '[a-z0-9-]+');
        Route::post('/modules/{module}', [ModuleController::class, 'store'])->where('module', '[a-z0-9-]+');
        Route::get('/modules/{module}/export', [ModuleController::class, 'export'])->where('module', '[a-z0-9-]+');
        Route::get('/modules/{module}/{record}', [ModuleController::class, 'show'])->where(['module' => '[a-z0-9-]+', 'record' => '.+']);
        Route::match(['put', 'patch'], '/modules/{module}/{record}', [ModuleController::class, 'update'])->where(['module' => '[a-z0-9-]+', 'record' => '.+']);
        Route::delete('/modules/{module}/{record}', [ModuleController::class, 'destroy'])->where(['module' => '[a-z0-9-]+', 'record' => '.+']);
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
    Route::get('/public/cms/pages/{slug}', [PublicController::class, 'cmsPage'])->middleware('throttle:public-contact');
    Route::get('/public/content/{type}', [PublicController::class, 'content'])->where('type', 'news|events|announcements|faq|courses')->middleware('throttle:public-contact');
    Route::get('/public/admissions/intakes', [WorkflowController::class, 'publicIntakes'])->middleware('throttle:public-contact');
    Route::post('/public/admissions/applications', [WorkflowController::class, 'submitAdmission'])->middleware('throttle:public-contact');

    Route::middleware(['auth:sanctum', ResolveTenant::class, AuthorizeTenantAction::class])->prefix('workflows')->group(function (): void {
        Route::post('/academic/setup', [WorkflowController::class, 'academicSetup']);
        Route::post('/enrollments', [WorkflowController::class, 'enroll']);
        Route::post('/attendance', [WorkflowController::class, 'markAttendance']);
        Route::post('/examinations', [WorkflowController::class, 'createExamination']);
        Route::post('/results', [WorkflowController::class, 'recordResult']);
        Route::post('/invoices', [WorkflowController::class, 'createInvoice']);
        Route::post('/payments', [WorkflowController::class, 'recordPayment']);
        Route::post('/cms/pages/publish', [WorkflowController::class, 'publishPage']);
        Route::post('/lms/courses', [WorkflowController::class, 'createCourse']);
        Route::post('/lms/lessons', [WorkflowController::class, 'createLesson']);
        Route::post('/admissions/setup', [WorkflowController::class, 'admissionSetup']);
    });

    Route::middleware('auth:sanctum')->any('/{path}', fn () => response()->json([
        'success' => false,
        'message' => 'The requested API resource is not implemented in the restored core.',
        'code' => 'NOT_IMPLEMENTED',
    ], 501))->where('path', '.*');
});
