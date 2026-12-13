# Unified portal architecture

Phase 24 is a presentation/orchestration layer over canonical student, guardian, employee, academic, financial, HR, operations, and communication services. Portal context resolves tenant, branch, workspace, user, selected child, academic year, locale, timezone, and authorization version server-side. Switching workspaces changes context but never unions permissions or duplicates business records.

Portal-specific persistence is limited to preferences, layouts, widgets, saved views, personal events, onboarding, service requests, feedback, access events, and export jobs. Dashboard values remain database-derived projections of authorized canonical records.
