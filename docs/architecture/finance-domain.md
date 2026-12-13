# Finance domain architecture

Phase 16 separates fee policy, student billing accounts, invoice obligations, payment intents and confirmed payments, allocations, receipts, credits, discounts, scholarships, waivers, credit notes, refunds, reversals, cashier operations, settlements, reconciliation, and outbox events. It does not introduce a competing general ledger. Issued invoices, confirmed payments, receipts, and financial history are append-only through controlled correction workflows.

All authoritative monetary values use exact PostgreSQL numerics and an explicit ISO currency. Client redirects and payment proof uploads are evidence only; provider verification or authorized cashier review creates a confirmed payment.
