# Attendance domain architecture

Student and employee attendance are separate record domains with shared policy, evidence, approval, locking, anomaly, reporting, and audit infrastructure. Student records are roster-based and derive eligibility from enrollment; employee records derive eligibility from employment and schedules. A QR/barcode identifies a card, not physical presence by itself.

Attendance status, raw arrival/departure events, credits, leave, approval, and locks are separate concepts. Unmarked is not absence until an explicit, approved finalization policy applies.
