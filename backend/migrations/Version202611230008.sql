-- SPEC-022: family-wide daily reservation ceilings for a future paid AI provider.
-- These are reservations, NOT measured spend; no prompts, student ids, or responses.
CREATE TABLE IF NOT EXISTS tutor_daily_budget (
    family_id UUID NOT NULL REFERENCES family(id) ON DELETE CASCADE,
    budget_date DATE NOT NULL,
    reserved_tokens BIGINT NOT NULL DEFAULT 0 CHECK (reserved_tokens BETWEEN 0 AND 100000),
    reserved_cents BIGINT NOT NULL DEFAULT 0 CHECK (reserved_cents BETWEEN 0 AND 1000),
    PRIMARY KEY (family_id, budget_date)
);
CREATE INDEX IF NOT EXISTS idx_tutor_daily_budget_date ON tutor_daily_budget (budget_date);
