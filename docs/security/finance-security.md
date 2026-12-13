# Finance security

Finance records inherit tenant and branch isolation, with student and child-specific statement access. Provider secrets are references, never frontend values. Payment commands require idempotency keys and transactional state changes. Webhooks require signature verification and replay protection. Direct storage URLs are not exposed for payment proofs or receipts. Refunds, reversals, waivers, discounts, and scholarship decisions require controlled approvals and audit events.
