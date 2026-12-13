# Session management

Sessions are opaque and inventory metadata is separate from raw session payloads. Sensitive actions require recent authentication. Revocation is explicit per session, other sessions, or all sessions; global revocation increments `security_version` and invalidates outstanding tokens/challenges.
