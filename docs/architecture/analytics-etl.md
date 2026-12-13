# Analytics ETL

ETL is idempotent, watermark/checkpoint driven, and retry-safe. Late events, corrections, reversals, voids, and rejected projections are recorded without mutating operational records. Checkpoints advance only after consistent processing and quality checks.
