-- SPEC-022: atomic, family-scoped daily quota for synthetic tutor demos.
-- No student identifiers, prompts or response bodies are stored.
CREATE TABLE IF NOT EXISTS tutor_daily_usage (
    family_id UUID NOT NULL REFERENCES family(id) ON DELETE CASCADE,
    guardian_id UUID NOT NULL REFERENCES app_user(id) ON DELETE CASCADE,
    usage_date DATE NOT NULL,
    request_count INTEGER NOT NULL DEFAULT 0 CHECK (request_count >= 0 AND request_count <= 20),
    PRIMARY KEY (family_id, guardian_id, usage_date)
);
CREATE INDEX IF NOT EXISTS idx_tutor_daily_usage_expiry ON tutor_daily_usage (usage_date);
