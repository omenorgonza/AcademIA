# Review 1 — Phase 002 (in progress)

Scope: Symfony HTTP bootstrap, domain selector for evaluable materials, existing planning domain.

## Findings and fixes
- **Blocker:** Domain enums declared in unrelated PHP files would not be loaded by Composer PSR-4. Fixed: one file per enum.
- **Blocker:** Symfony dependencies were not declared in composer.json. Fixed: framework-bundle and yaml.
- **Important:** HTTP endpoint existed without an HTTP-level automated test. Added health endpoint tests (GET 200, POST 405).
- **Security:** The application has no student-facing endpoints; no actual student data should be entered before permissions/authentication and privacy are implemented.
- **Educational correctness:** The current selector allows all validated material in topics marked `in_progress`; fine-grained coverage (pages/concepts) has not been implemented. Do not use to generate real evaluations yet.

## Evidence
GitHub Actions for previous branch head `23db4c24657599410e6a564140d3c182ddbeb3a5`: success. New commit verification pending.

## Gate
The second review (regression and integration) is **not yet completed**. Do not open PR #2 before it is complete and all checks have passed.
