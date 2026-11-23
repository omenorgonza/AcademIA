-- SPEC-022-D: provider-level failure circuit, no network calls or student data.
CREATE TABLE IF NOT EXISTS tutor_provider_circuit (
    provider_key VARCHAR(64) PRIMARY KEY,
    consecutive_failures INTEGER NOT NULL DEFAULT 0 CHECK (consecutive_failures BETWEEN 0 AND 3),
    blocked_until TIMESTAMPTZ,
    last_failure_at TIMESTAMPTZ,
    CHECK (consecutive_failures = 3 OR blocked_until IS NULL)
);
