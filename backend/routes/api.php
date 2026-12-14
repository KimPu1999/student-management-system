<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\StudentController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\AnalyticsController;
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
        Route::get('/analytics/executive', [AnalyticsController::class, 'executive']);
        Route::get('/modules', [ModuleController::class, 'catalog']);
        Route::get('/modules/{module}', [ModuleController::class, 'index'])->where('module', '[a-z0-9-]+');
        Route::post('/modules/{module}', [ModuleController::class, 'store'])->where('module', '[a-z0-9-]+');
        Route::get('/modules/{module}/export', [ModuleController::class, 'export'])->where('module', '[a-z0-9-]+');
        Route::get('/modules/{module}/{record}', [ModuleController::class, 'show'])->where(['module' => '[a-z0-9-]+', 'record' => '.+']);
        Route::match(['put', 'patch'], '/modules/{module}/{record}', [ModuleController::class, 'update'])->where(['module' => '[a-z0-9-]+', 'record' => '.+']);
        Route::delete('/modules/{module}/{record}', [ModuleController::class, 'destroy'])->where(['module' => '[a-z0-9-]+', 'record' => '.+']);
        Route::apiResource('students', StudentController::class)->except(['create', 'edit']);
        Route::get('/portal/overview', [WorkflowController::class, 'portalOverview']);
        Route::get('/portal/notifications', [WorkflowController::class, 'portalNotifications']);
        Route::post('/portal/notifications/{notification}/read', [WorkflowController::class, 'markNotificationRead']);
        Route::get('/communication/conversations/{conversation}/messages', [WorkflowController::class, 'conversationMessages']);
        Route::post('/communication/messages', [WorkflowController::class, 'sendMessage']);
        Route::post('/communication/messages/report', [WorkflowController::class, 'reportMessage']);
        Route::post('/communication/campaigns', [WorkflowController::class, 'createNotificationCampaign']);
        Route::post('/portal/announcements/acknowledge', [WorkflowController::class, 'acknowledgeAnnouncement']);
        Route::post('/portal/service-requests', [WorkflowController::class, 'createPortalServiceRequest']);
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
        Route::post('/guardians/link', [WorkflowController::class, 'linkGuardian']);
        Route::post('/guardians/safeguarding', [WorkflowController::class, 'recordGuardianSafeguarding']);
        Route::post('/attendance', [WorkflowController::class, 'markAttendance']);
        Route::post('/examinations', [WorkflowController::class, 'createExamination']);
        Route::post('/results', [WorkflowController::class, 'recordResult']);
        Route::post('/academic/transcripts/generate', [WorkflowController::class, 'generateTranscript']);
        Route::post('/academic/certificates/issue', [WorkflowController::class, 'issueCertificate']);
        Route::post('/invoices', [WorkflowController::class, 'createInvoice']);
        Route::post('/finance/discounts/apply', [WorkflowController::class, 'applyDiscount']);
        Route::post('/finance/scholarships/award', [WorkflowController::class, 'awardScholarship']);
        Route::post('/payments', [WorkflowController::class, 'recordPayment']);
        Route::post('/student-transfers/request', [WorkflowController::class, 'requestStudentTransfer']);
        Route::post('/student-transfers/approve', [WorkflowController::class, 'approveStudentTransfer']);
        Route::post('/refunds/request', [WorkflowController::class, 'requestRefund']);
        Route::post('/refunds/approve', [WorkflowController::class, 'approveRefund']);
        Route::post('/cms/pages/publish', [WorkflowController::class, 'publishPage']);
        Route::post('/lms/courses', [WorkflowController::class, 'createCourse']);
        Route::post('/lms/lessons', [WorkflowController::class, 'createLesson']);
        Route::post('/lms/enrollments', [WorkflowController::class, 'enrollCourse']);
        Route::post('/lms/progress', [WorkflowController::class, 'recordLessonProgress']);
        Route::post('/assignments', [WorkflowController::class, 'createAssignment']);
        Route::post('/assignments/submit', [WorkflowController::class, 'submitAssignment']);
        Route::post('/assignments/evaluate', [WorkflowController::class, 'evaluateAssignment']);
        Route::post('/quizzes', [WorkflowController::class, 'createQuiz']);
        Route::post('/quizzes/attempts/start', [WorkflowController::class, 'startQuizAttempt']);
        Route::post('/quizzes/attempts/submit', [WorkflowController::class, 'submitQuizAttempt']);
        Route::post('/quizzes/submissions/evaluate', [WorkflowController::class, 'evaluateQuizSubmission']);
        Route::post('/quizzes/results/publish', [WorkflowController::class, 'publishQuizResult']);
        Route::post('/admissions/setup', [WorkflowController::class, 'admissionSetup']);
        Route::post('/admissions/review', [WorkflowController::class, 'reviewAdmission']);
        Route::post('/admissions/approve', [WorkflowController::class, 'approveAdmission']);
        Route::post('/admissions/convert', [WorkflowController::class, 'convertAdmission']);
        Route::post('/hr/attendance', [WorkflowController::class, 'markEmployeeAttendance']);
        Route::post('/hr/leave', [WorkflowController::class, 'requestLeave']);
        Route::post('/hr/salary/assign', [WorkflowController::class, 'assignSalaryStructure']);
        Route::post('/payroll/tax/configure', [WorkflowController::class, 'configurePayrollTax']);
        Route::post('/health/visits', [WorkflowController::class, 'recordClinicVisit']);
        Route::post('/health/profiles', [WorkflowController::class, 'updateHealthProfile']);
        Route::post('/health/medications/authorize', [WorkflowController::class, 'authorizeMedication']);
        Route::post('/health/medications/administer', [WorkflowController::class, 'administerMedication']);
        Route::post('/timetable', [WorkflowController::class, 'createTimetable']);
        Route::post('/timetable/publish', [WorkflowController::class, 'publishTimetable']);
        Route::post('/timetable/occurrences', [WorkflowController::class, 'scheduleLessonOccurrence']);
        Route::post('/assets/register', [WorkflowController::class, 'registerFixedAsset']);
        Route::post('/assets/depreciate', [WorkflowController::class, 'depreciateFixedAsset']);
        Route::post('/assets/dispose', [WorkflowController::class, 'disposeFixedAsset']);
        Route::post('/transport/assign', [WorkflowController::class, 'assignTransport']);
        Route::post('/transport/trips/dispatch', [WorkflowController::class, 'dispatchTransportTrip']);
        Route::post('/transport/boarding', [WorkflowController::class, 'recordTransportBoarding']);
        Route::post('/transport/dropoff', [WorkflowController::class, 'recordTransportDropoff']);
        Route::post('/transport/guardian-handover', [WorkflowController::class, 'recordTransportGuardianHandover']);
        Route::post('/transport/gps/positions', [WorkflowController::class, 'recordTransportGpsPosition']);
        Route::post('/transport/eta', [WorkflowController::class, 'recordTransportEta']);
        Route::post('/transport/maintenance', [WorkflowController::class, 'recordTransportMaintenance']);
        Route::post('/transport/fees', [WorkflowController::class, 'createTransportFee']);
        Route::post('/inventory/movements', [WorkflowController::class, 'recordStockMovement']);
        Route::post('/inventory/purchase-orders', [WorkflowController::class, 'createPurchaseOrder']);
        Route::post('/inventory/goods-receipts', [WorkflowController::class, 'receiveGoods']);
        Route::post('/library/borrow', [WorkflowController::class, 'borrowBook']);
        Route::post('/library/return', [WorkflowController::class, 'returnBook']);
        Route::post('/library/renew', [WorkflowController::class, 'renewBook']);
        Route::post('/library/reserve', [WorkflowController::class, 'reserveBook']);
        Route::post('/library/fines/assess', [WorkflowController::class, 'assessLibraryFine']);
        Route::post('/hostel/allocate', [WorkflowController::class, 'allocateHostelBed']);
        Route::post('/hostel/roll-call', [WorkflowController::class, 'recordHostelRollCall']);
        Route::post('/hostel/incidents', [WorkflowController::class, 'reportHostelIncident']);
        Route::post('/hostel/guardian-handover', [WorkflowController::class, 'recordHostelGuardianHandover']);
        Route::post('/hostel/emergency-muster', [WorkflowController::class, 'startHostelEmergencyMuster']);
        Route::post('/hostel/fees', [WorkflowController::class, 'createHostelFee']);
        Route::post('/payroll/run', [WorkflowController::class, 'runPayroll']);
        Route::post('/payroll/pay', [WorkflowController::class, 'payPayroll']);
        Route::post('/accounting/reports', [WorkflowController::class, 'generateAccountingReport']);
        Route::post('/communication/announcements/publish', [WorkflowController::class, 'publishAnnouncement']);
    });

    Route::middleware('auth:sanctum')->any('/{path}', fn () => response()->json([
        'success' => false,
        'message' => 'The requested API resource is not implemented in the restored core.',
        'code' => 'NOT_IMPLEMENTED',
    ], 501))->where('path', '.*');
});
