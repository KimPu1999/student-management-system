# MFA policy

TOTP uses a maintained standards-compatible implementation, 30-second steps, narrow clock drift, encrypted secrets, five-minute opaque challenges, five attempts per challenge, and ten hashed single-use recovery codes. Privileged roles require MFA. Enrollment is incomplete until an initial valid code is confirmed. Secrets and recovery codes are never logged or returned from ordinary profile endpoints.
