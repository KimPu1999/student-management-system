# Dashboard security

Dashboard metrics are tenant/branch scoped and permission checked server-side. Widget visibility is not authorization. Private responses must not be shared through a public cache. Tenant switching cancels private requests, invalidates prior query keys, resets branch context, and revalidates membership/entitlements before rendering new data.
