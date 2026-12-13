# Analytics warehouse model

The `analytics` PostgreSQL schema contains slowly changing dimensions, domain facts, ETL checkpoints/runs, quality results, and lineage. Fact grain is explicit and source references are unique to prevent retry duplication. Personal identifiers are minimized; canonical records remain authoritative.
