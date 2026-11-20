# SPEC-004 — Second code review / regressions

## Scope
Recheck final diff, prior access boundary guarantees, password adapter behavior and frontend compatibility.

## Regression checks
- Credential implementation is reachable through an application-level port; domain has no Symfony imports.
- Invalid and oversized passwords do not authenticate; hashes differ for identical plaintext on separate calls.
- Existing 003 PostgreSQL security tests still run, including revoked identities and cross-family records.
- 002 curriculum rules (only validated and taught materials) remain tested.
- 001 planning priorities remain tested.
- Frontend TypeScript build remains part of the same CI.
- No routes accepting credentials or personal pupil information added in this phase.

## Residual risks
Registration, account verification, reset, sessions, CSRF and rate limiting have not been implemented. System must remain closed to pupil accounts. Byte limit is explicit and needs UX explanation when registration is built.

Result: scoped regression inspection complete, pending final successful CI before PR.
