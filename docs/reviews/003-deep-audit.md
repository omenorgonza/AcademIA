# SPEC-003 — Intensive milestone audit (PR #3)

## Threat model
**Assets:** pupils' materials, marks, family associations, authentication data and evaluation history.

**Attackers:** logged-out visitors, student attempting to read sibling resources, another family's guardian, revoked user, compromised parent account, abusive API consumer.

**Trust boundaries:** browser -> Symfony -> authorization service -> DBAL/PostgreSQL -> scoped record. Frontend cannot supply its own authorization role. AI must not receive pupil material before parental consent and family data controls are implemented.

## Security findings
- **High, resolved:** A student membership could be associated with someone else's student profile. Added DB-level composite FK with identity and regression coverage.
- **High, resolved:** Deactivated user could retain membership access. Membership lookup now joins active accounts.
- **High, blocked by design:** No authentication, session, CSRF, rate limiting, family-scoped HTTP endpoints, parental consent or account recovery. The system **must not** accept real student accounts or content yet; only the nonsensitive health endpoint is public.
- **Medium, deferred:** Schema is a development bootstrap SQL file, not a proper tracked migration series with rollback strategy. Replace before production.
- **Medium, deferred:** Backend access unit/integration tests lack adversarial authenticated HTTP tests; include before launch.
- **Medium, deferred:** Secret management, encrypted backups, retention and deletion procedures not implemented.
- **Low, deferred:** Supply-chain checks beyond Composer installation and frontend build are not yet automated.

## Regression and operability
- Automated CI tests run against PostgreSQL 17 and use transactions to roll back fixtures.
- PHP syntax lint, PHPUnit, TypeScript build on every branch push.
- Codespaces preview is development-only. Keep forwarded ports private; do not use minors' real names.
- Prior planning and curriculum tests execute in the same suite.

## Release decision
**Acceptable for an internal foundation PR only. NOT acceptable for public deployment.**
Do not enable student registration or material endpoints until outstanding high-priority requirements are implemented and verified.

Final CI on the final commit is a prerequisite to opening PR #3.
