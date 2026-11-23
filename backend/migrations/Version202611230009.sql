-- SPEC-022-C: operation-level accounting, only synthetic internal use.
-- No student identifiers, prompts, response contents or model payloads.
CREATE TABLE IF NOT EXISTS tutor_budget_operation (
    operation_id UUID PRIMARY KEY,
    family_id UUID NOT NULL,
    guardian_id UUID NOT NULL REFERENCES app_user(id) ON DELETE CASCADE,
    budget_date DATE NOT NULL,
    reserved_tokens INTEGER NOT NULL CHECK (reserved_tokens BETWEEN 1 AND 8192),
    reserved_cents INTEGER NOT NULL CHECK (reserved_cents BETWEEN 1 AND 100),
    status VARCHAR(12) NOT NULL DEFAULT 'reserved' CHECK (status IN ('reserved', 'settled')),
    actual_tokens INTEGER,
    actual_cents INTEGER,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    settled_at TIMESTAMPTZ,
    FOREIGN KEY (family_id, budget_date)
        REFERENCES tutor_daily_budget(family_id, budget_date) ON DELETE CASCADE,
    CHECK (
        (status = 'reserved' AND actual_tokens IS NULL AND actual_cents IS NULL AND settled_at IS NULL)
        OR (status = 'settled' AND actual_tokens BETWEEN 0 AND reserved_tokens
            AND actual_cents BETWEEN 0 AND reserved_cents AND settled_at IS NOT NULL)
    )
);
CREATE INDEX IF NOT EXISTS idx_tutor_budget_operation_date
    ON tutor_budget_operation (budget_date, status);
