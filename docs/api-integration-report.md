# API integration report

The current frontend calls `/api/v1/auth/login`. The recovered Laravel route contract now defines login, authenticated `me`, and logout endpoints, plus CORS configuration for the local Vite origin. In dependency-free mode, login returns an explicit `AUTH_SERVICE_UNAVAILABLE` response and protected prefixes fail closed. Authentication, CSRF/Sanctum, sessions, security dashboard APIs, and domain API resources cannot be executed until the canonical Laravel dependencies and database are available.
