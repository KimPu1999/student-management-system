# Accounting security

Accounting books, accounts, journals, ledgers, subledgers, bank statements, budgets, and financial statements inherit tenant and branch isolation. Maker-checker approval separates journal creation from posting. Locked periods reject posting; posted journals are corrected through reversals or controlled adjustments, never in-place edits. Source-event keys and recurring occurrence keys prevent duplicate posting. Provider secrets and imported statements remain private, and reports expose only authorized financial scopes.
