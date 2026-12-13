# Mobile application module

Phase 26 covers one Flutter shell and five authorized workspaces: student, teacher, parent/guardian, employee, and applicant. It integrates canonical Phase 02-25 APIs. Mobile-specific persistence is limited to cache metadata, offline manifests/assets, resumable learning positions, user-owned drafts/outbox, synchronization state, deep-link audit, and redacted support events.

The first source foundation is `mobile/lib/main.dart`; it intentionally does not use mock domain records or claim completed platform workflows.
