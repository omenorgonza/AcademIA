# SPEC-009 — Symfony HTTP authentication and default-deny API

## Scope
- Install Symfony SecurityBundle, rate limiter, and DB-backed user provider.
- Login via JSON POST /api/auth/login; sessions using HttpOnly and SameSite=Strict cookies; throttle repeated failures.
- GET /api/auth/me returns only authenticated actor ID (no email, roles, hash, material or child data).
- Logout invalidates the session.
- GET /api/health remains public.
- All other /api routes require ROLE_USER; authenticated users receive **no family roles** until membership is checked in the Access application layer.
- Persisted user must remain active at session refresh; deactivated user cannot keep using an existing session.
- End-to-end tests cover anonymous access, correct/wrong login, missing user, logout and disabled users, as well as prior multi-family boundary tests.

## Release safety
Only a development authentication foundation. Do not create real users or ingest student data until parental consent, CSRF considerations, email verification, password reset, audit logging, production secret and TLS management, infrastructure rate-limiting, and family-resource HTTP authorization are independently audited.
