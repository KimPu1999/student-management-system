# Mobile API integration

The mobile client reuses `/api/v1/auth/mobile/token`, `/api/v1/auth/me`, `/api/v1/devices/push-token`, portal bootstrap/workspace/capability projections, applicant projections, communications, and notifications. The proposed mobile boundary is `/api/v1/mobile/`, `/api/v1/mobile-devices/`, `/api/v1/mobile-sync/`, and `/api/v1/mobile-notifications/`; the current dependency-light probe fail-closes these prefixes until Laravel is installed.
