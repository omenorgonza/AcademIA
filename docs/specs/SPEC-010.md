# SPEC-010 — HTTP authorization boundary for family resources

## Scope
- An authenticated session can check access to an academic resource with GET /api/families/{familyId}/resources/{resourceId}/access.
- Actor identity **only** comes from Symfony Security server session, never from any path/query/body user ID or role.
- ResourceAccessService loads active membership and verifies family, role, student identity and resource through the DBAL adapters.
- Return `{"allowed":true}` only for authorized reads. Do not return student names, grades or materials.
- Return 401 for anonymous requests; 404 for missing, other-family, revoked membership, student on sibling resource and all other forbidden resources.
- Test real PostgreSQL + Symfony HTTP for guardian own-family access, cross-family denial, student sibling boundary and revocations.
- Preserve health route, login/logout, backend unit tests and React demo.

## Out of scope and deployment restrictions
There is no public endpoint to read or modify actual school records yet. Parentally approved enrollment and consent, resource data retention, audit trail and comprehensive CSRF protections for future writes remain mandatory before real data is allowed.
