# EDUCORE Phase 01–30 feature traceability matrix

This matrix links the requested phase surface to executable repository evidence. A “baseline” status means the named slice is implemented and tested; it does not claim that every policy, provider, report, or platform gate in that phase is complete.

| Phase | Implemented surface | Authoritative evidence | Status |
|---:|---|---|---|
| 01 | Laravel application boot, configuration, HTTP kernel, local startup | `backend/artisan`, `backend/bootstrap/app.php`, `Makefile`, `backend/tests/run.php` | Baseline verified |
| 02 | Sanctum login/token, logout/revocation, password recovery routes, email verification, TOTP MFA, recovery/security/session APIs | `backend/app/Http/Controllers/Api/AuthController.php`, `backend/routes/api.php`, `backend/tests/security.php` | Baseline verified; mail/device UI/provider remain |
| 03 | Tenant memberships, workspace resolution, branch-scoped records, cross-tenant denial | `backend/app/Http/Middleware/ResolveTenant.php`, `backend/database/phase-03-tenancy.sql`, `backend/tests/workflow.php` | Verified baseline |
| 04 | Role assignments, permission catalog, deny-by-default tenant middleware, module registry | `backend/app/Http/Middleware/AuthorizeTenantAction.php`, `backend/config/modules.php`, `backend/database/phase-04-authorization.sql` | Baseline verified; detailed policy catalog remains |
| 05 | Live dashboard counts, trends, performance, attendance, finance, notifications, calendar, activities | `backend/app/Http/Controllers/Api/DashboardController.php`, `frontend/src/main.tsx`, `/api/v1/dashboard/overview`, workflow acceptance | Verified baseline |
| 06 | Student CRUD, enrollment, admission review/approval/conversion, student transfer request/approval | `backend/app/Http/Controllers/Api/StudentController.php`, `WorkflowController.php`, `/workflows/student-transfers/*`, `phase-06-students.sql` | Baseline verified; documents/guardians/lifecycle remain |
| 07 | Academic year/period/grade/class/section/subject setup and enrollment | `WorkflowController::academicSetup`, `phase-07-academics.sql`, acceptance | Baseline verified; full curriculum/scheduling policies remain |
| 08 | Employee/teacher records, attendance, leave, payroll run/payment | `WorkflowController.php`, `/workflows/hr/*`, `/workflows/payroll/*`, `phase-08-employees.sql`, `phase-18-hr-payroll.sql` | Baseline verified; full HR policy surface remains |
| 09 | Guardian/family administration, relationship approval/history/access grants/account linking, custody/restrictions/pickup | `WorkflowController::linkGuardian`, `recordGuardianSafeguarding`, `phase-09-guardians.sql`, acceptance | Baseline verified; consent versioning, document verification, and parent portal remain |
| 10 | Student and employee attendance recording plus dashboard rates | `WorkflowController::markAttendance`, `phase-10-attendance.sql`, dashboard acceptance | Baseline verified; policies/reports remain |
| 11 | Timetable draft/version/publication and lesson occurrence scheduling | `WorkflowController::createTimetable`, `publishTimetable`, `scheduleLessonOccurrence`, `phase-11-timetable.sql`, acceptance | Baseline verified; solver/conflicts/substitutions/calendar UI remain |
| 12 | Examination registration, exam/session tables, transcript/certificate issuance | `WorkflowController::createExamination`, `generateTranscript`, `issueCertificate`, `phase-12-examinations.sql` | Baseline verified; full exam delivery/incident workflows remain |
| 13 | Result/GPA calculation, transcript versions, certificate sequencing and verification token | `WorkflowController::recordResult`, `generateTranscript`, `issueCertificate`, `phase-13-grading.sql` | Baseline verified; moderation/publication/report cards remain |
| 14 | LMS course/lesson versions, enrollment/progress, question-bank quiz attempts/evaluation/publication | `WorkflowController::createCourse`, `createLesson`, `enrollCourse`, `recordLessonProgress`, `createQuiz`, `startQuizAttempt`, `submitQuizAttempt`, `evaluateQuizSubmission`, `publishQuizResult`, `phase-14-lms.sql`, `phase-15-assignments.sql`, acceptance | Baseline verified; media/offline/completion services remain |
| 15 | Assignment publication, student submission versions, evaluation and grade publication | `WorkflowController::createAssignment`, `submitAssignment`, `evaluateAssignment`, `phase-15-assignments.sql` | Baseline verified; files/rubrics/peer review remain |
| 16 | Invoice/payment/receipt posting, discount application, scholarship award/allocation, refund request/approval, invoice balance restoration | `WorkflowController::createInvoice`, `applyDiscount`, `awardScholarship`, `recordPayment`, `requestRefund`, `approveRefund`, `phase-16-finance.sql`, acceptance | Baseline verified; reconciliation and full financial controls remain |
| 17 | Balanced payment/refund journals, ledger-ready lines, and accounting report aggregation | `WorkflowController::postPaymentJournal`, `postRefundJournal`, `generateAccountingReport`, `/workflows/accounting/reports`, `phase-17-accounting.sql`, acceptance balance/report-job assertions | Baseline verified; full statements, bank reconciliation, closing, and accounting integration remain |
| 18 | Employee attendance/leave, salary structure/benefits, tax policy, payroll calculation/payment | `WorkflowController::assignSalaryStructure`, `configurePayrollTax`, `runPayroll`, `payPayroll`, `phase-18-hr-payroll.sql`, acceptance | Baseline verified; full HR policy/final settlement/payslip/accounting remain |
| 19 | Book catalogue, borrow/return, renewals, reservations/waiting list, and fine assessment | `WorkflowController::borrowBook`, `returnBook`, `renewBook`, `reserveBook`, `assessLibraryFine`, `phase-19-library.sql`, acceptance | Baseline verified; digital delivery, acquisitions, and circulation reporting remain |
| 20 | Route/subscription/assignment, trip dispatch/manifests, boarding/drop-off/guardian handover, GPS/ETA, maintenance, fee billing | `WorkflowController::assignTransport`, `dispatchTransportTrip`, `recordTransportBoarding`, `recordTransportDropoff`, `recordTransportGuardianHandover`, `recordTransportGpsPosition`, `recordTransportEta`, `recordTransportMaintenance`, `createTransportFee`, `phase-20-transport.sql`, acceptance | Baseline verified; inspections/geofences/emergency/reconciliation remain |
| 21 | Hostel hierarchy/bed allocation, roll call/incidents, guardian handover, emergency muster, fee billing | `WorkflowController::allocateHostelBed`, `recordHostelRollCall`, `reportHostelIncident`, `recordHostelGuardianHandover`, `startHostelEmergencyMuster`, `createHostelFee`, `phase-21-hostel.sql`, acceptance | Baseline verified; leave/outpass/visitor/meals/maintenance/reconciliation remain |
| 22 | Clinic/health/medication, inventory stock movements/purchasing/receipts, fixed assets/depreciation/disposal | `WorkflowController::recordClinicVisit`, `updateHealthProfile`, `authorizeMedication`, `administerMedication`, `recordStockMovement`, `createPurchaseOrder`, `receiveGoods`, `registerFixedAsset`, `depreciateFixedAsset`, `disposeFixedAsset`, `phase-22-operations.sql`, acceptance | Baseline verified; campus maintenance, asset assignments, and full clinical reports remain |
| 23 | Direct conversations/messages, message moderation/evidence, notification campaign queue/delivery rows, announcements, recipients, notification inbox/read/acknowledgement | `WorkflowController::sendMessage`, `conversationMessages`, `reportMessage`, `createNotificationCampaign`, `publishAnnouncement`, `phase-23-communications.sql`, acceptance | Baseline verified; external provider delivery, meetings, and moderation decisions remain |
| 24 | Portal overview/access events, service requests, role metadata, mobile workspace shells | `WorkflowController::portalOverview`, `createPortalServiceRequest`, `AuthController::me`, `mobile/lib/main.dart`, `phase-24-portals.sql` | Baseline verified; full role-specific aggregation remains |
| 25 | Public CMS/content/contact/auth/admissions website workflows | `website/app/*`, `PublicController.php`, `WorkflowController::submitAdmission`, website build and acceptance | Baseline verified; provider/document delivery remains |
| 26 | Flutter secure login, MFA challenge, workspace selection, role-aware shells and live module cards | `mobile/lib/main.dart`, `mobile/lib/l10n/*`, `phase-26-mobile.sql` | Source integrated; Flutter compiler unavailable |
| 27 | Tenant-scoped executive analytics from transactional tables with privacy/provider state | `backend/app/Http/Controllers/Api/AnalyticsController.php`, `/api/v1/analytics/executive`, `phase-27-analytics-ai.sql`, acceptance | Baseline verified; warehouse/AI provider/RAG remain |
| 28 | No distinct source/specification identified | Repository audit and `docs/phase-30-actual-audit.md` | Missing source |
| 29 | Makefile, deployment files, recovery/migration documentation | `Makefile`, `deploy/`, `infrastructure/production/`, recovery reports | Partial; production deployment/backup run unavailable |
| 30 | Integrated acceptance, MFA security acceptance, builds, lint, isolation/revocation evidence | `backend/tests/workflow.php`, `backend/tests/security.php`, `docs/phase-30-actual-audit.md` | Partial integration gate; production NO-GO |

## Verification commands

The database-backed commands are opt-in and must target a disposable PostgreSQL cluster:

```text
make lint
make check
make acceptance
make security-acceptance
make build
git diff --check
```

Browser screenshots, Flutter compilation, Docker/deployment, provider delivery, backup/restore, and production credentials remain explicitly unverified.
