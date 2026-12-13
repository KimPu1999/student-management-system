# MFA policy

The current Laravel baseline implements RFC 6238-compatible TOTP verification in the application layer with 30-second steps and a ±1-step clock window, encrypted secrets, ten-minute opaque challenges, five attempts per challenge, and ten hashed single-use recovery codes. MFA is enforced once enabled for the account; an organization-wide privileged-role requirement is not yet wired. Enrollment is incomplete until an initial valid code is confirmed. Secrets and recovery codes are returned only during setup and are not exposed by ordinary profile endpoints.
