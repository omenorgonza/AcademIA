# Code review 1 — Composer dependency consistency

**Root cause:** The repository had no committed `backend/composer.lock`, while an existing Codespace had a stale local lock with missing Symfony/Doctrine packages. Composer refused to install and Symfony\Component\Dotenv\Dotenv was missing at runtime.

**Fix:** The full Composer lock was generated from current `composer.json` on PHP 8.4 in GitHub Actions and committed to the repository. Removed the temporary lock-generation workflow immediately after obtaining the file.

**Prevention:** `composer validate --strict --no-check-publish` now executes before installation. PRs which change dependencies without updating the lock file fail CI.

**Scope/security:** No web/API endpoints, student records, authorization policies or credentials were modified. Package resolution takes place through trusted Composer upstreams using the Composer ecosystem and its integrity metadata.

**Review 1:** complete; build/CI verification still required.
