# Mobile workspace context

The backend resolves user, tenant, branch, workspace, selected child, locale, timezone, and authorization version. Context switches cancel requests, invalidate tenant-scoped providers and caches, disconnect realtime subscriptions, and revalidate membership. Cached role labels are never authorization decisions.
