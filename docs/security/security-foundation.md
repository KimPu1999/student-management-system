# Security foundation

Secure defaults include strict tenant membership, UUIDs, input validation at the intended Laravel boundary, generic auth errors, request correlation IDs, security headers, private storage as the future default, and audit logging without credentials/tokens. CORS must be explicit and credentialed wildcard CORS is prohibited. Production secrets are environment-only.
