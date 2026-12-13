# Mobile offline database

The server contract in `phase-26-mobile.sql` defines scoped cache metadata/resources, offline manifests/assets, learning positions, personal notes, assignment/attendance/operations drafts, and message outbox. Every protected cache entry carries environment, tenant, user, workspace, branch/child context, resource version, authorization context, expiry, and classification. The client must use Drift/SQLite migrations and reviewed encryption for confidential persistence; SQLite alone is not encryption.
