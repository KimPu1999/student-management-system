# Materialized aggregates

Approved aggregates must expose source cutoff, refresh time, metric version, timezone, currency, and provisional/final status. Unique indexes and non-overlapping refresh jobs are required before concurrent refresh is enabled. Stale data is disclosed rather than presented as live.
