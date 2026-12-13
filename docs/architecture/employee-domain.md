# Employee domain architecture

An employee is a tenant-owned identity separate from a global user account. A teacher is an employee with eligible teaching responsibilities; staff can hold operational or administrative responsibilities, and one employee may hold both. Employment periods, department/designation assignments, branch assignments, contracts, qualifications, credentials, and teaching assignments are historical records rather than mutable profile blobs.

Account linking is explicit and verified. Employment designation does not grant RBAC permissions automatically. Existing `teaching_assignments.teacher_user_id` records are preserved; the Phase 08 `employee_id` field is additive and unresolved mappings remain pending until reviewed.
