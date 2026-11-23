-- SPEC-022-F: latch at most one half-open recovery probe per cooldown cycle.
-- Does not store personal or academic data. An unresolved probe blocks further attempts.
ALTER TABLE tutor_provider_circuit
    ADD COLUMN IF NOT EXISTS probe_lease_id UUID;
