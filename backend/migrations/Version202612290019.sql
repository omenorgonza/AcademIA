-- SPEC-041 (A-12): every granted lease UUID, kept after the lease purge so an ID is never reused.
-- Only the UUID and the provider key: no family, student, prompt or response data.
CREATE TABLE IF NOT EXISTS tutor_provider_lease_id (
    lease_id UUID PRIMARY KEY,
    provider_key VARCHAR(64) NOT NULL
);
INSERT INTO tutor_provider_lease_id (lease_id, provider_key)
SELECT lease_id, provider_key FROM tutor_provider_lease
ON CONFLICT (lease_id) DO NOTHING;
