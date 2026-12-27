-- SPEC-028: code-only sessions for synthetic "Demo N" students.
-- Only hashes of one-time codes are stored; accounts are rotated on every redemption.
CREATE TABLE IF NOT EXISTS student_access_account (
    user_id UUID PRIMARY KEY REFERENCES app_user(id) ON DELETE CASCADE,
    family_id UUID NOT NULL,
    student_id UUID NOT NULL UNIQUE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    FOREIGN KEY (family_id, student_id) REFERENCES student_profile(family_id, id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS student_access_code (
    token_hash CHAR(64) PRIMARY KEY,
    family_id UUID NOT NULL,
    student_id UUID NOT NULL,
    issued_by UUID NOT NULL REFERENCES app_user(id) ON DELETE CASCADE,
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    expires_at TIMESTAMPTZ NOT NULL,
    used_at TIMESTAMPTZ,
    FOREIGN KEY (family_id, student_id) REFERENCES student_profile(family_id, id) ON DELETE CASCADE,
    CHECK (expires_at > created_at),
    CHECK (used_at IS NULL OR used_at >= created_at)
);
CREATE INDEX IF NOT EXISTS idx_student_access_code_student
    ON student_access_code (family_id, student_id);
