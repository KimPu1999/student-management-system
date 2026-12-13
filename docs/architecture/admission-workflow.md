# Admission workflow

Intakes are tenant-owned and branch-eligible. Applications use immutable UUIDs plus tenant-scoped references and explicit states: draft, submitted, under review, information required, interview scheduled, waitlisted, approved, rejected, withdrawn, expired, and registered. Approval-to-student conversion is transactional, idempotent, quota-aware, duplicate-reviewed, and audited. Internal review notes are never exposed to applicants.
