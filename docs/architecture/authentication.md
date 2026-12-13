# Phase 02 authentication architecture

Authentication is separate from tenant authorization. The intended state machine is:

`unauthenticated → credentials_verified → email_verification_required | mfa_enrollment_required | mfa_challenge_required → authenticated`.

Account-level states (`pending_email_verification`, `pending_approval`, `active`, `suspended`, `disabled`, `archived`) are evaluated independently from tenant membership state. Pending MFA credentials never authorize normal workspace routes. Web uses Sanctum stateful sessions; mobile uses scoped expiring tokens only after complete authentication.
