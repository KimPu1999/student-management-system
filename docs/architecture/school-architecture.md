# School architecture

EDUCORE models an educational organization as a tenant. A tenant owns profile, branding, settings, academic configuration, onboarding, memberships, domains, subscription, usage, and audit scope. A branch is a tenant-owned operational unit and is never a tenant. Campuses belong to branches; buildings, floors, and rooms use composite tenant foreign keys to prevent cross-tenant references.
