# SPEC-003 — Review 2: regression and integration

**Scope:** independently recheck the final implementation against previous SPEC-001 and SPEC-002 guarantees.

## Regression checks
- Existing planning tests still execute as part of full backend PHPUnit run.
- Previous Symfony health endpoint and curriculum restrictions remain covered by tests.
- Resource lookup requires a server-retrieved active membership in the same family.
- Students cannot edit parental material; parents cannot inspect another family's resources.
- Revocation works both for user account and membership.
- PostgreSQL rejects cross-family resource/student associations and cross-user student membership.
- The frontend demo remains buildable and has no new access to family data.
- The preview scripts do not deliberately expose database ports.

## CI evidence
- PostgreSQL 17 integration service and migration run automatically in GitHub Actions.
- Run 44705239257: backend/frontend success; latest commit checks must pass before PR.

## Limitations
The tests prove the access policy and DB schema, **not** an authenticated HTTP request flow: no student data endpoint is published. End-to-end session/authentication and persistent onboarding will be developed in a subsequent increment.

**Review 2:** completed for this limited infrastructure increment; no remaining blockers inside the enabled feature surface.
