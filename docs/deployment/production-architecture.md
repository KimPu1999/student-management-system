# Production architecture

Public TLS ingress terminates at an approved edge and forwards only HTTP application traffic to the private application network. PostgreSQL, Redis, storage, workers, and monitoring are private. Development, testing, staging, and production must use separate credentials, databases, Redis instances, storage, provider projects, and monitoring scopes.

The compose definition is a provider-independent starting point, not a claim of high availability. Managed PostgreSQL/Redis are preferred when their backup, PITR, TLS, and access controls are verified.
