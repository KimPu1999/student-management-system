# Transport domain architecture

Phase 20 separates vehicles and capacity, driver/crew records, versioned routes and stops, subscriptions and student assignments, daily trips and manifests, boarding/drop-off and guardian handover, transport attendance, GPS telemetry/latest positions, tracking sessions, geofences/ETAs, maintenance/fuel, incidents, and billing/accounting links. A route is not a trip, a seat assignment is not proof of boarding, and a GPS position is not a student's exact location.

Active copy-like constraints protect concurrent circulation: vehicle capacity and seat allocation must be checked transactionally, active boarding/drop-off identities are unique, and stale GPS data is labeled rather than presented as live.
