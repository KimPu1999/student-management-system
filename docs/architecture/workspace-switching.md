# Workspace switching

Workspace selection is a server-validated operation. The client may remember the last selected eligible tenant/branch for convenience, but it cannot authorize access. Switching tenants clears branch context, cancels private requests, invalidates prior tenant query keys, reloads branding/settings/branches, and re-evaluates membership and permissions. Suspended, archived, or revoked workspaces are denied.
