# EDUCORE Phase 01–30 verification matrix

This matrix is based on current executable files and tests, not on the presence of implementation reports alone.

| Phase | Area | Current evidence | Status |
|---:|---|---|---|
| 01 | Foundation | Laravel 11.44.7 boots; Composer lock/vendor and HTTP-kernel smoke tests pass | Verified for recovered core |
| 02 | Authentication/security | Sanctum session/token login, CSRF flow, verified admin, rate limiting | Verified for recovered core |
| 03 | Tenancy/branches | Tenant membership middleware, UUID migrations, dashboard and cross-tenant denial | Verified for recovered core |
| 04 | Authorization | Membership isolation exists; role/policy enforcement incomplete | Partially implemented |
| 05 | Dashboard | Database-backed overview controller returns live disposable-DB counts | Verified for recovered core |
| 06 | Students/admissions | Student Eloquent list/create/update/archive verified; admissions CRUD absent | Partially implemented |
| 07 | Academics | SQL contract exists; Laravel domain implementation absent | Unverified |
| 08 | Employees | SQL contract exists; Laravel domain implementation absent | Unverified |
| 09 | Guardians | SQL contract exists; Laravel domain implementation absent | Unverified |
| 10 | Attendance | SQL contract exists; dashboard table query is conditional | Unverified |
| 11 | Timetable/operations | SQL contract exists; Laravel domain implementation absent | Unverified |
| 12 | Examinations | SQL contract exists; Laravel domain implementation absent | Unverified |
| 13 | Grading | SQL contract exists; Laravel domain implementation absent | Unverified |
| 14 | LMS | SQL contract exists; Laravel domain implementation absent | Unverified |
| 15 | Assignments | SQL contract exists; Laravel domain implementation absent | Unverified |
| 16 | Finance | SQL contract exists; Laravel domain implementation absent | Unverified |
| 17 | Accounting | SQL contract exists; Laravel domain implementation absent | Unverified |
| 18 | HR/payroll | SQL contract exists; Laravel domain implementation absent | Unverified |
| 19 | Library | SQL contract exists; Laravel domain implementation absent | Unverified |
| 20 | Transport | SQL contract exists; Laravel domain implementation absent | Unverified |
| 21 | Hostel | SQL contract exists; Laravel domain implementation absent | Unverified |
| 22 | Campus/operations | SQL contract exists; Laravel domain implementation absent | Unverified |
| 23 | Communication | SQL contract exists; Laravel domain implementation absent | Unverified |
| 24 | Portals | Website portal landing routes exist; authenticated portal APIs absent | Partially implemented |
| 25 | Website admissions | Public website build and contact API verified; online admission workflow absent | Partially implemented |
| 26 | Mobile | Flutter shell and localization assets exist; API integration cannot be compiled here | Unverified |
| 27 | Analytics/AI | SQL contract exists; Laravel services absent | Unverified |
| 28 | Phase source | No Phase 28 report or implementation directory exists in the repository | Missing |
| 29 | Deployment/recovery | Deployment documents exist; no end-to-end deployment run | Unverified |
| 30 | Integration/security gate | Reports exist; full automated/browser/security evidence absent | Blocked |

Existing reports should be upgraded only after the corresponding runtime tests pass against a disposable PostgreSQL database. Current global blockers are recorded in [recovery-report.md](./recovery-report.md).
