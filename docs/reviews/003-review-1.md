# SPEC-003 — Review 1: code quality and security

**Scope:** diff against main for family access domain, DBAL persistence, PostgreSQL schema, Codespaces preview and CI.

## Issues found and resolved
1. **Blocker, DBAL 4 compatibility:** Passing `['url' => DSN]` directly to DriverManager fails. All consumers now use `ConnectionFactory` and `DsnParser` (Doctrine DBAL 4).
2. **Blocker, PostgreSQL boolean parameters:** Binding PHP `false` without an explicit boolean type produced invalid text input. Fixed in tests using `ParameterType::BOOLEAN`.
3. **Critical authorization integrity:** A student membership could reference another student's profile in the same family. Composite FK `(family_id, student_id, user_id)` now enforces the identity relationship; dedicated PostgreSQL regression test added.
4. **Revocation:** Membership query now verifies both active membership and active user. Tests cover both cases.
5. **Data protection:** No resource APIs exposed until authentication and family-scoped authorization are wired. Do not use real pupil data.

## Architecture
- Policy and service use explicit repository ports; SQL stays in DBAL adapters.
- Authentication identity must originate from the server security context; never from an HTTP body.
- PostgreSQL enforces family boundaries through composite foreign keys.
- Codespaces starts preview processes, but this is development-only and not a production deployment.

## CI evidence
- Run 44705239257 on commit `887a998268e34a94d8a1889eb3c510a5647d26eb` completed successfully with backend PostgreSQL tests and frontend build.
- Later documentation commits require their own checks before PR.

**Review 1:** completed; critical findings corrected.
