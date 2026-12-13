# Tenant isolation

Isolation relies on authenticated membership checks, fail-closed tenant context, tenant-aware policies, composite database constraints, namespaced cache/storage/job keys, and restricted audit access. Required tests cover multiple tenants, shared users, branch-restricted users, mismatched identifiers, revoked memberships, suspended tenants, exports, files, cache, and queued work. RLS is not claimed until configured and integration-tested.
