# Accounting domain architecture

Phase 17 adds a separate accrual-based double-entry accounting layer over Phase 16 source transactions. Journals are the posting source; posted ledger entries are immutable projections of approved journals; account balances and financial statements are rebuildable projections. Phase 16 invoices, payments, receipts, scholarships, refunds, and settlements are not duplicated.

Journals carry explicit debit and credit lines, source-event identity, period identity, currency, approval, posting, and reversal history. Accounting event inbox/posting records provide idempotent integration with Phase 16 finance events. No unsupported accounting or regulatory compliance claim is made without institution-specific professional review.
