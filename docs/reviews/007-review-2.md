# Code review 2 — Dependency and runtime regression

- Confirm that the full composer.lock includes `symfony/dotenv`, `symfony/framework-bundle`, `doctrine/dbal`, `symfony/password-hasher`, `symfony/yaml` and `symfony/string`.
- Check `composer validate --strict` and `composer install` on a clean GitHub Actions runner, matching the user command.
- Verify PHPUnit and PostgreSQL integration suite remain green.
- Verify frontend build and dev HTTP smoke test remain green; neither changed in this fix.
- Confirm temporary workflow with extra write permission is deleted; ordinary CI does not require write access.
- Confirm the existing Codespace will require `git pull` followed by `composer install` to replace the stale local dependencies; no Codespace rebuild should be necessary.

**Review 2:** complete at code-review level; green final CI mandatory before merge.
