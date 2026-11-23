-- SPEC-023-B: new synthetic-only encrypted notes, no plaintext migration.
-- Existing academic titles remain plaintext until independently designed conversion.
CREATE TABLE IF NOT EXISTS study_private_note (
    family_id UUID NOT NULL,
    activity_id UUID NOT NULL,
    student_id UUID NOT NULL,
    ciphertext TEXT NOT NULL CHECK (length(ciphertext) BETWEEN 50 AND 20000),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    PRIMARY KEY (family_id, activity_id),
    FOREIGN KEY (family_id, activity_id) REFERENCES study_activity(family_id, id) ON DELETE CASCADE,
    FOREIGN KEY (family_id, student_id) REFERENCES student_profile(family_id, id) ON DELETE CASCADE
);
