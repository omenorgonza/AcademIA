# SPEC-004 — First code review

Scope: password credentials, Symfony adapter, identity port, specification and CI changes.

## Findings
- **Architecture:** first iteration put Symfony PasswordHasher directly in the domain namespace. Fixed by introducing `Identity/CredentialHasher` port and `Infrastructure/Security/SymfonyCredentialHasher` adapter.
- **Password safety:** enforced 12–72 **bytes** for the selected `auto` algorithm (bcrypt currently), avoiding silent truncation beyond bcrypt's 72-byte limit. Passwords never logged or stored in plaintext.
- **Hashing:** Symfony's password hasher includes a random salt; the test verifies distinct hashes, successful verification and rejection of incorrect credentials.
- **Security:** no unauthenticated registration or login endpoint has been exposed. Rate limiting, session configuration, parental consent and user-provider integration remain a hard prerequisite before deployment.
- **DI:** explicitly mapped the credential port to the Symfony adapter.

## Evidence
Automated CI must pass on final change. Tests exercise both the new adapter and unchanged access, curriculum and planning code.

Result: review 1 code inspection complete; no public authentication release authorized.
