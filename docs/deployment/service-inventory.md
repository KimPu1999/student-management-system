# Production service inventory

| Service | Runtime/port | Dependencies | Health/scale | Owner |
|---|---|---|---|---|
| Nginx edge | nginx/80 | backend, frontend, website | `/health`; horizontal edge scaling | Platform |
| Laravel API | PHP-FPM/9000 | PostgreSQL, Redis, private storage | authenticated API health; stateless replicas | Backend |
| React admin | nginx/80 | build artifact | static replicas/CDN | Frontend |
| Public website | Node/3000 | canonical API as configured | HTTP root; stateless replicas | Web |
| Queue worker | PHP CLI | Redis, PostgreSQL | queue depth; scale by workload | Backend |
| Scheduler | Laravel scheduler | Redis, PostgreSQL | singleton lease; one active scheduler | Backend |
| PostgreSQL | managed/self-hosted | private network, backup | provider health/PITR | DBA |
| Redis | managed/self-hosted | private network | ping/eviction/replication | Platform |

The repository does not contain production credentials, domains, provider resources, or measured capacity; those remain deployment inputs.
