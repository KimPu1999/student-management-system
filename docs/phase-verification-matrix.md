# EDUCORE Phase 01–30 verification matrix

This matrix is based on current executable files and tests, not on the presence of implementation reports alone.

| Phase | Area | Current evidence | Status |
|---:|---|---|---|
| 01 | Foundation | Laravel 11.44.7 boots; Composer lock/vendor and HTTP-kernel smoke tests pass | Verified for recovered core |
| 02 | Authentication/security | Sanctum session/token login, CSRF flow, signed email verification, password recovery, profile/password APIs, TOTP MFA/recovery codes, security/session/login-history endpoints, and rate limiting | Partially implemented; configured production mail delivery and device-management UI remain |
| 03 | Tenancy/branches | Tenant membership middleware, UUID migrations, dashboard and cross-tenant denial | Verified for recovered core |
| 04 | Authorization | Tenant membership isolation, role-aware middleware, protected Super Administrator provisioning, and unprivileged denial verified | Partially implemented; detailed role/branch policy mapping remains |
| 05 | Dashboard | Database-backed overview controller returns live disposable-DB counts, finance/admissions/attendance metrics, recent payments/activity | Verified for recovered core |
| 06 | Students/admissions | Student CRUD, transactional enrollment, public intake/application submission, and phase admissions schema | Partially implemented; review/approval/conversion remain |
| 07 | Academics | Phase SQL migrated; catalog exposes academic-years/programs/subjects/classes/sections/teacher assignments through real tables | Partially implemented; domain workflows/policies remain |
| 08 | Employees | Phase SQL migrated; employees/teacher registry is catalogued and tenant-scoped | Partially implemented; HR workflows remain |
| 09 | Guardians | Phase SQL migrated; guardians and family groups are catalogued | Partially implemented; relationship workflows remain |
| 10 | Attendance | Phase SQL migrated; attendance records/policies/anomalies are catalogued and dashboard reads daily records | Partially implemented; marking/policy flows remain |
| 11 | Timetable/operations | Phase SQL migrated; timetable and room/operations tables are catalogued | Partially implemented; scheduling workflows remain |
| 12 | Examinations | Phase SQL migrated; examinations/schedules are catalogued and dashboard reads upcoming records | Partially implemented; exam workflows remain |
| 13 | Grading | Phase SQL migrated; grading tables are catalogued | Partially implemented; calculation/approval workflows remain |
| 14 | LMS | Phase SQL migrated; courses/modules/resources are catalogued; transactional course/version and lesson/version/content workflows pass acceptance | Partially implemented; delivery, assignment, progress, and assessment workflows remain |
| 15 | Assignments | Phase SQL migrated; assignments/submissions are catalogued | Partially implemented; submission/grading workflows remain |
| 16 | Finance | Phase SQL migrated; transactional invoice/payment/allocation/receipt workflow and dashboard totals are live | Partially implemented; refunds, discounts, scholarships, and full financial controls remain |
| 17 | Accounting | Phase SQL migrated; payment posts a balanced double-entry journal with verified debit/credit totals | Partially implemented; reports/reconciliation workflows remain |
| 18 | HR/payroll | Phase SQL migrated; HR/payroll tables are catalogued | Partially implemented; payroll calculation/workflows remain |
| 19 | Library | Phase SQL migrated; catalog/loans/fines tables are catalogued | Partially implemented; circulation workflows remain |
| 20 | Transport | Phase SQL migrated; routes/vehicles/assignments are catalogued | Partially implemented; dispatch workflows remain |
| 21 | Hostel | Phase SQL migrated; buildings/rooms/allocations are catalogued | Partially implemented; allocation workflows remain |
| 22 | Campus/operations | Phase SQL migrated; inventory/assets/health/maintenance tables are catalogued | Partially implemented; operational workflows remain |
| 23 | Communication | Phase SQL migrated; notifications/templates/messages are catalogued | Partially implemented; provider delivery remains |
| 24 | Portals | Public portal routes, authenticated tenant module APIs, and Flutter student/teacher/guardian live module cards exist | Partially implemented; role-specific portal domain APIs remain |
| 25 | Website admissions | Public website build/contact/auth pages, intake discovery, and online admission submission verified | Partially implemented; CMS rendering and document/review workflow remain |
| 26 | Mobile | Flutter secure-token login, workspace selection, selected-tenant storage, live module-backed portal cards, profile/settings routes, and localization assets exist | Partially implemented; Flutter/Dart compilation unavailable |
| 27 | Analytics/AI | Phase SQL migrated; analytics/AI-related tables are catalogued; no model/provider integration is claimed | Partially implemented |
| 28 | Phase source | No Phase 28 report or implementation directory exists in the repository | Missing |
| 29 | Deployment/recovery | Deployment documents exist; no end-to-end deployment run | Unverified |
| 30 | Integration/security gate | Full phase migration, API smoke suite, frontend/website production builds, authenticated dashboard/module/security/session checks are evidenced; browser, mobile, financial-integrity, and production deployment gates remain | Partially implemented |

Existing reports should be upgraded only after the corresponding runtime tests pass against a disposable PostgreSQL database. Current global blockers are recorded in [recovery-report.md](./recovery-report.md).
