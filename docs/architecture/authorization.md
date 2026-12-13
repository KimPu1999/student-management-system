# Authorization architecture

Authorization is deny-by-default and centralized. Every protected operation evaluates authentication completeness, account state, tenant context, tenant lifecycle, membership, branch scope, module implementation, subscription entitlement, permission/action, resource scope, and recent-auth/MFA requirements.

Effective permissions are computed from active, time-valid role assignments plus explicitly valid delegated grants. Platform roles are separate from tenant roles. A role's scope cannot be widened by combining unrelated roles or by client-provided identifiers. Frontend checks are navigation hints only; Laravel policies/gates and server-side services remain authoritative.
