# Analytics architecture

Phase 27 adds a rebuildable derived analytics layer over canonical Phase 01-26 records. Extraction consumes approved events/checkpoints, validates staging, writes tenant-scoped facts/dimensions, refreshes governed aggregates, and serves permission-aware APIs. Analytics failures must not block operational transactions.
