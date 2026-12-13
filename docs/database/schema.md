# Database schema

`backend/database/schema.sql` defines the Phase 01 PostgreSQL foundation. `phase-02-auth.sql` adds account security records. `phase-03-tenancy.sql` adds tenant profiles, branding, onboarding, campuses, buildings, floors, rooms, domains, subscriptions, usage, status history, and ownership transfers. UUIDs, foreign keys, tenant-scoped uniqueness, composite tenant constraints, indexes, UTC timestamps, and explicit delete behavior are included. Laravel migrations should be generated from these contracts after dependencies can be installed.
