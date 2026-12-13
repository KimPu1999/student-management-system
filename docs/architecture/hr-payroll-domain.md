# HR and payroll domain architecture

Phase 18 reuses Phase 08 employee identities and Phase 10 attendance/leave evidence. Employment contracts, salary structures, salary assignments, payroll input snapshots, payroll entries, approvals, salary payments, payslips, final settlements, and accounting links remain separate. Approved payroll snapshots are immutable; corrections are controlled adjustments or reruns, never silent edits.

Payroll is calculated from approved attendance/leave/overtime inputs and versioned compensation policies. Payment initiation is not confirmed disbursement. Phase 17 journals remain the accounting authority; payroll emits idempotent accounting links rather than duplicating ledger records.
