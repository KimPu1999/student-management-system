# Phase 26 API coverage

Reused families: `/api/v1/auth/mobile/token`, `/api/v1/auth/me`, `/api/v1/devices/push-token`, portal bootstrap/workspaces/capabilities, applicant projections, conversations, and notifications. Added probe boundaries: `/api/v1/mobile/`, `/api/v1/mobile-devices/`, `/api/v1/mobile-sync/`, and `/api/v1/mobile-notifications/`; they fail closed until Laravel authentication and persistence are configured.
