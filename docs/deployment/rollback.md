# Rollback procedure

1. Declare the incident and freeze overlapping deployments.
2. Select the last approved compatible release and obtain change approval.
3. Set `PREVIOUS_RELEASE_TAG` and `CONFIRM_ROLLBACK=yes` for `deploy/scripts/rollback.sh`.
4. Verify health, queue processing, authentication, tenant isolation, and critical read paths.
5. Do not automatically restore an old database; it can lose valid transactions.
6. Use expand-and-contract migrations and an independently approved PITR only when database recovery is necessary.

The script does not automate destructive schema rollback or database restore.
