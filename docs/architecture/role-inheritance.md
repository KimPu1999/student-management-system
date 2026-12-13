# Role inheritance

Inheritance is explicit, tenant-scoped, cycle-free, and depth-limited. Tenant roles cannot inherit protected platform roles. Inherited permissions are displayed separately and never widen resource scope. Parent changes require effective-permission recalculation, cache invalidation, delegation revalidation, and audit events.
