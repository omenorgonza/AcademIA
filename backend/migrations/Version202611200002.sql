-- Case-insensitive uniqueness protects identity lookups from ambiguous accounts.
-- Production migration management and duplicate-data remediation are deferred.
CREATE UNIQUE INDEX IF NOT EXISTS idx_app_user_email_ci ON app_user (lower(email));
