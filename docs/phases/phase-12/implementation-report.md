# Phase 12 implementation report

## Executive summary

Phase 12 adds the examination and assessment data foundation over the existing academic, employee, attendance, timetable, and guardian boundaries. It covers examination configuration, registration/eligibility, delivery sessions, question versioning, confidential paper snapshots, attempts, answer revisions, final submissions with hashes, numeric marking, evaluation moderation, admit-card verification tokens, incidents, and approved score snapshots.

## Implemented

- `backend/database/phase-12-examinations.sql` with tenant-safe examination records, question/paper versioning, attempt/submission history, marking/evaluation/moderation, scheduling/seating/invigilator records, and report/import/export jobs.
- `backend/database/phase-12-permission-catalog.sql` with examination, question-bank, attempt, marking, moderation, result, and report permissions.
- `WorkflowController` now exposes tenant-safe session/paper preparation, attempt start, answer/revision save, submission hashing, marking/evaluation, moderation, admit-card/token issuance, and incident recording workflows.
- Registration governance now includes eligibility reviews, accommodation approval, and makeup request approval.
- `backend/tests/workflow.php` verifies the complete registration-to-delivery-to-moderation chain against disposable PostgreSQL.
- Examination-domain, assessment-security, privacy, and module documentation.

## Deferred

Solver integration, full question editor/paper authoring, strict online timer enforcement, objective-marking providers, PDF/QR rendering, private storage, notifications, React/Flutter UI, browser verification, screenshots, and reporting/export jobs remain deferred.

Grading/report-card workflows remain deferred to a later phase.

## Decision

**PARTIAL / runtime-verified baseline.** The core delivery chain is verified on disposable PostgreSQL; production readiness still depends on the deferred provider, client, reporting, and deployment controls.
