# Student domain architecture

A student is a tenant-owned educational identity, not necessarily a user account. Admission applications, profiles, enrollments, guardians, documents, medical records, history, transfers, graduation, and alumni records are separate bounded concerns. The internal UUID is canonical; student/application references are generated, tenant-scoped, immutable public identifiers and never credentials.

Academic year/class/section relationships remain provisional until Phase 07 canonical academic entities exist. Enrollment may remain `pending_academic_assignment`; arbitrary class strings are not used as permanent academic records.
