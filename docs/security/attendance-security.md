# Attendance security

Attendance operations require authenticated, tenant/branch-scoped authorization and eligible student enrollment or active employment. Scanner devices are scoped, revocable, and do not receive unrestricted tokens. Idempotency keys and database uniqueness prevent duplicate events. Pickup credentials are never accepted as attendance credentials.
