# Multi-tenancy

Every tenant-owned row carries `tenant_id`; membership and role assignment are unique by tenant/user/role. Tenant resolution must come from trusted routing plus authenticated membership, never from an unchecked request field. Queries fail closed without context. Branches, campuses, buildings, floors, and rooms use same-tenant composite foreign keys in the Phase 03 schema. Workspace switching resets branch context and invalidates tenant-scoped state. PostgreSQL RLS is a future hardening option and is not claimed as implemented.
