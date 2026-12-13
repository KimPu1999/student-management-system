# Mobile authentication

Mobile reuses the Phase 02 Sanctum mobile-token and MFA contracts. Tokens belong in platform secure storage, never SQLite, logs, or push payloads. Biometric unlock may release an eligible local session but cannot replace server authorization or required MFA. Logout revokes the server token when online, detaches push registration, closes realtime state, and purges protected local state; offline logout is reported as local-only.
