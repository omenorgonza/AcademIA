-- SPEC-022-E: provider-wide short-lived concurrency leases.
-- Never stores family IDs, student data, prompts, or model responses.
CREATE TABLE IF NOT EXISTS tutor_provider_lease (
    lease_id UUID PRIMARY KEY,
    provider_key VARCHAR(64) NOT NULL REFERENCES tutor_provider_circuit(provider_key),
    state VARCHAR(10) NOT NULL DEFAULT 'active' CHECK (state IN ('active', 'released')),
    acquired_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    expires_at TIMESTAMPTZ NOT NULL,
    released_at TIMESTAMPTZ,
    CHECK (expires_at > acquired_at),
    CHECK (
        (state = 'active' AND released_at IS NULL)
        OR (state = 'released' AND released_at IS NOT NULL)
    )
);
CREATE INDEX IF NOT EXISTS idx_tutor_provider_lease_active
    ON tutor_provider_lease (provider_key, expires_at) WHERE state = 'active';
CREATE INDEX IF NOT EXISTS idx_tutor_provider_lease_retention
    ON tutor_provider_lease (acquired_at);
