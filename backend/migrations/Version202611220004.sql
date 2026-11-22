-- SPEC-017 demo-only registration marker; this is NOT legal/parental consent.
CREATE TABLE IF NOT EXISTS demo_student_registration (
    student_id UUID PRIMARY KEY REFERENCES student_profile(id) ON DELETE CASCADE,
    family_id UUID NOT NULL REFERENCES family(id) ON DELETE CASCADE,
    guardian_id UUID NOT NULL REFERENCES app_user(id),
    confirmed_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    CONSTRAINT fk_demo_student_family FOREIGN KEY (family_id, student_id)
        REFERENCES student_profile(family_id, id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_demo_student_registration_family
    ON demo_student_registration(family_id, student_id);
