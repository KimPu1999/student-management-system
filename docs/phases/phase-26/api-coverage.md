# Phase 26 API coverage

Reused families: `/api/v1/auth/token`, `/api/v1/auth/mfa/verify`, `/api/v1/auth/me`, `/api/v1/devices/push-token`, `/api/v1/portal/overview`, `/api/v1/portal/resources/{resource}`, `/api/v1/portal/service-requests`, portal account linking, conversations, notifications, and LMS offline sync. Added probe boundaries: `/api/v1/mobile/`, `/api/v1/mobile-devices/`, `/api/v1/mobile-sync/`, and `/api/v1/mobile-notifications/`; they fail closed until their dedicated contracts are configured.
