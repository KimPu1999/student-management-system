# System architecture

EDUCORE is a shared-database, tenant-scoped SaaS. Laravel is the target backend framework; the checked-in PHP boundary is a dependency-light probe that keeps local health/config checks runnable while Composer access is blocked. React/Vite and Next.js manifests define the intended web applications. PostgreSQL is the source of truth; Redis is used for cache, queue, and rate limiting.

Boundaries: platform administration, identity/access, tenancy, school management, and future domain modules. Controllers remain thin; domain actions, policies, resources, and jobs belong under `backend/app` once Laravel is installed.
