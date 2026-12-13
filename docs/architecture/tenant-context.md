# Tenant context and resolution

Tenant context is resolved before route model binding. Trusted selectors may be an authorized tenant UUID/slug, a verified domain mapping, or a previously selected workspace context. Domain resolution identifies a tenant but does not grant access. The authenticated user must have an active tenant membership, and branch access is checked independently.

Conflicting route/domain/workspace selectors are rejected. Context is cleared in request and job cleanup. Tenant-owned queries fail closed without context. Cache keys, storage paths, jobs, notifications, and audit records include tenant scope. Application-level scoping and PostgreSQL constraints are the Phase 03 target; PostgreSQL RLS is not claimed as implemented.
