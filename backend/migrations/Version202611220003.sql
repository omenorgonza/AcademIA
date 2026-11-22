-- SPEC-016. Credential material is stored only as a SHA-256 digest.
CREATE TABLE IF NOT EXISTS guardian_invitation (
    id UUID PRIMARY KEY,
    family_id UUID NOT NULL REFERENCES family(id) ON DELETE CASCADE,
    issuer_id UUID NOT NULL REFERENCES app_user(id) ON DELETE CASCADE,
    invited_email TEXT NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    expires_at TIMESTAMPTZ NOT NULL,
    accepted_at TIMESTAMPTZ,
    CHECK (invited_email = lower(invited_email)),
    CHECK (expires_at > created_at),
    CHECK (accepted_at IS NULL OR accepted_at >= created_at)
);
CREATE INDEX IF NOT EXISTS idx_guardian_invitation_issuer
    ON guardian_invitation (family_id, issuer_id, created_at);
