# Production security baseline

Production requires `APP_DEBUG=false`, private database/Redis, HTTPS, secret-manager values, non-root containers where compatible, restricted administrative access, environment separation, redacted logs, dependency/SBOM review, signed release artifacts, and explicit approval before deployment or store submission.
