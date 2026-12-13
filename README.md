# EDUCORE Student Management System

Phase 01 foundation for a multi-tenant education SaaS platform. The repository is intentionally split into independently deployable applications: `backend`, `frontend`, `website`, and `mobile`.

## Quick start

```bash
cp .env.example .env
make dev
```

The dependency-light development API runs at `http://localhost:8000`. It exposes health/readiness/config endpoints and returns a clear `503` when PostgreSQL is not configured. The browser foundation is in `frontend/index.html` and can be opened directly for a static UI preview.

For the intended production stack, install PHP/Laravel dependencies, Node.js dependencies, PostgreSQL, Redis, Docker, and Flutter as described in [docs/local-development.md](docs/local-development.md). The current machine lacks Docker, Redis, Flutter, and a running PostgreSQL service; these are recorded as blockers, not silently simulated.

## Architecture

- Backend: Laravel target architecture, Sanctum, PostgreSQL, Redis, versioned API.
- Frontend: React + TypeScript + Vite target architecture, with an accessible dependency-light preview.
- Website: Next.js target architecture and a semantic public-site preview.
- Mobile: Flutter/Riverpod/GoRouter target architecture manifest.
- Infrastructure: Docker Compose, Nginx, Mailpit, PostgreSQL, Redis.

See [docs/phases/phase-01/implementation-report.md](docs/phases/phase-01/implementation-report.md) for the actual verification status.

