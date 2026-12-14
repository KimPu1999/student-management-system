# Phase 15 implementation report

## Executive summary

Phase 15 adds the additive homework, assignment, project, submission, evaluation, academic-integrity, and online-quiz persistence contract over Phases 01–14.

## Implemented

- `backend/database/phase-15-assignments.sql` with 57 assignment, submission, project, evaluation, integrity, quiz, integration, and reporting tables.
- `backend/database/phase-15-permission-catalog.sql` with tenant, branch, student, and child-scoped assignment permissions.
- Assignment architecture, security, module, roadmap, and verification documentation.
- Fail-closed API boundary for `/api/v1/assignments/`, `/api/v1/homework/`, `/api/v1/projects/`, `/api/v1/submissions/`, and `/api/v1/quizzes/`.

## Runtime baseline and deferred work

Laravel workflow endpoints now cover assignment publication/submission/evaluation and grade publication, assignment attachments and deadline extensions, submission-file metadata with pending scan state, rubric creation/linking/scoring, feedback, grade-review decisions, and peer-review policy/allocation/submission. Disposable PostgreSQL acceptance passed these flows and the existing quiz chain. Private file scanning/delivery, queue and notification workers, quiz/assignment React and Flutter clients, PDF/CSV/XLSX jobs, academic-integrity provider integration, browser verification, and screenshots remain deferred.

## Decision

**NO-GO for Phase 16.** The assignment and quiz contracts are prepared, but runtime submission, evaluation, marking, and integration verification remain blocked.
