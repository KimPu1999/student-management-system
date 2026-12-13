# Timetable domain architecture

Bell schedules, periods, slots, cycles, timetable identities, versions, recurring entries, scheduling groups, dated lesson occurrences, reservations, exceptions, substitutes, and attendance links are separate concepts. Recurring entries describe planned teaching; occurrences describe actual dates; attendance sessions remain the Phase 10 recording boundary.

Published versions are immutable. Draft edits use optimistic concurrency and independent validation. Generation never publishes automatically. All authoritative resource conflicts are revalidated transactionally by the backend.
