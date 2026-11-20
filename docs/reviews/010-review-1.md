# SPEC-010 — Review 1: authorization trust boundary

## Scope
Controller, router, dependency injection and adversarial HTTP test against PostgreSQL.

## Findings and corrections
- **Critical:** actor identity is extracted only from Symfony Security's authenticated `DatabaseUser` and is not accepted from request query/body. The test attempts to spoof `userId` and `role=guardian` while logged in as a pupil; access remains denied.
- **High:** a family/resource not in scope and an absent resource are both converted to a 404, avoiding existence leaks. Only a boolean `allowed` is returned for success; no pupil data.
- **High:** existing service checks active family membership and allows students to read only their own resources, whereas guardians may read resources within their family.
- **Medium, resolved:** the first route requirement accepted arbitrary 36-character hex/dash sequences; now uses a canonical UUID-shaped requirement to reject malformed identifiers before DB queries.
- **Security:** no writable resource routes, materials, grades, names or PII are exposed.
- **Testing:** the fixture script creates disposable test identities and family records. The script is intended for CI only; avoid manual execution against persistent databases.

**Review 1:** complete; latest CI required before PR.
