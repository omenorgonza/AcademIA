# SPEC-010 — Review 2: end-to-end regression

- Symfony security continues returning 401 for anonymous access and handles session/login/logout on PostgreSQL.
- Real HTTP smoke exercises: authenticated guardian own-family access, guardian denial outside family, student own-resource access, student sibling denial, cross-family denial, missing resource and malformed UUID denial, spoofed guardian role ignored, and immediate revocation of membership.
- Backend suite still covers family policy, student identity/profile FK, account disabling, course restrictions and planner. PostgreSQL 17 is used on CI.
- Frontend demo build and HTTP probe unaffected; no new UI writes or data collection.
- No query accepts a supplied actor identity; controller resolves it on the server.
- No actual child or family names are included in responses.

**Review 2:** complete in scope; final CI on the last commit required.
