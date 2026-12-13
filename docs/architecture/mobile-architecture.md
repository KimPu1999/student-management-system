# Mobile architecture

Phase 26 establishes one Flutter application with five server-authorized workspaces: student, teacher, parent/guardian, employee, and applicant. The mobile client is a projection and synchronization client; PostgreSQL and the existing Laravel domain services remain authoritative.

The intended feature-first layers are data, domain, application, and presentation. Riverpod owns scoped session/context state, GoRouter owns guarded navigation, and Dio is the shared HTTP boundary. Flutter is currently represented by a minimal compilable foundation in `mobile/lib/main.dart`; full platform integration remains blocked until the SDK and dependencies are available.

Existing Phase 02 device/session, Phase 14 LMS offline, Phase 23 notification, Phase 24 portal, and Phase 25 applicant contracts are reused. Phase 26 adds only mobile lifecycle and synchronization records.
