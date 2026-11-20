# Codespaces recovery — review 2 (regression verification)

- Changes restricted to Codespace devcontainer configuration and documentation; backend/frontend application behavior not changed.
- Node 22 feature, PHP workspace service, PostgreSQL 17, bind mount, postCreate dependency install and forwarded private ports retained.
- Removed only two lifecycle additions: Docker-outside-of-Docker feature and automatic postStart server launcher. Docker CLI is therefore not expected inside workspace.
- CI continues to run full backend PHP syntax/tests/PostgreSQL integration and frontend TypeScript production build.
- Data volume remains declared and unchanged. Codespace recreation should avoid deleting volumes.
- No assertion of interactive startup success absent creation logs.

Result: second review complete, pending CI on final commit.
