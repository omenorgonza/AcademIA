# SPEC-003 — Quality gate

Required before PR #3:
- Review 1: security, code structure, dependency boundaries, schema and functional requirements.
- Review 2: regressions with SPEC-001/002, complete test suite and PostgreSQL isolation tests.
- Deep audit: every three PRs or on a major milestone, whichever occurs first. PR #3 triggers a deep audit before merge recommendation.
- No student-facing resource endpoints before authentication, parental consent and authorization are fully functional.

Status: **NOT YET COMPLETE**. Track CI and manual findings here before PR.
