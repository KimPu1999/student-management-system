# Phase 25 implementation report

## Executive summary

Phase 25 adds the additive public-school website, CMS, applicant, and online-admissions persistence/security contract over Phase 01–24 tenant, academic, portal, communication, finance, and identity foundations.

## Implemented

- `backend/database/phase-25-website-admissions.sql` with 55 public website, CMS, admission, applicant, inquiry, consent, metric, and job tables.
- `backend/database/phase-25-permission-catalog.sql` with website, CMS, admissions, applicant, inquiry, and reporting permissions.
- Website/admissions architecture, security, module, roadmap, implementation, and verification documentation.
- Fail-closed API boundary for `/api/v1/website/`, `/api/v1/cms/`, `/api/v1/admissions/`, `/api/v1/applicant/`, and `/api/v1/public/`.
- Runtime tenant-aware CMS publication, public intake/application submission, and authenticated admission review/approval/conversion; the global website slug collision was repaired by deriving a stable tenant-specific platform slug.
- Additive tenant scoping for public contact submissions, tenant-filtered admin contact-message listing, and a dashboard-safe module endpoint; platform-level contact submissions without a tenant remain unassigned rather than being exposed to a school workspace.
- Tenant-scoped admission document registration, scan-state transitions, and reviewer decisions, with compatibility for the repository's pre-existing `storage_path`/`verification_status` schema and the Phase 25 `storage_key`/`scan_status` contract.

## Blocked/deferred

Host resolution, React CMS/applicant-specific clients, private document delivery, payment integration, queues, browser/accessibility/performance/security verification, screenshots, and provider-backed automated website/admissions tests remain deferred.

## Decision

**NO-GO for Phase 26.** Tenant-aware runtime publication and applicant review/conversion are verified; host isolation, document, payment, provider, and platform gates remain incomplete.
