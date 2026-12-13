# Dashboard architecture

Dashboards use a canonical widget registry. Each widget declares its key, translation keys, kind, required permission, optional entitlement, workspace types, and availability. The backend remains the source of metrics and authorization. Dashboard layouts and user navigation preferences are persisted per user/workspace in Phase 05 schema contracts; browser preferences are convenience state only.
