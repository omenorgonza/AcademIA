-- SPEC-030: append-only guardian reviews of automatic exercise corrections.
-- The newest review is the effective one; older rows stay as the audit trail.
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'uq_study_exercise_owner') THEN
        ALTER TABLE study_exercise ADD CONSTRAINT uq_study_exercise_owner UNIQUE (family_id, student_id, id);
    END IF;
END $$;
CREATE TABLE IF NOT EXISTS study_exercise_review (
    id UUID PRIMARY KEY,
    family_id UUID NOT NULL,
    student_id UUID NOT NULL,
    exercise_id UUID NOT NULL,
    -- The account may be deleted later; the review and its date are kept.
    reviewer_id UUID REFERENCES app_user (id) ON DELETE SET NULL,
    decision VARCHAR(16) NOT NULL CHECK (decision IN ('confirmed', 'overridden')),
    comment_ciphertext TEXT CHECK (length(comment_ciphertext) BETWEEN 50 AND 20000),
    created_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp(),
    -- Same family and student as the exercise; deleting the exercise (family, profile) cascades.
    CONSTRAINT fk_study_exercise_review_exercise FOREIGN KEY (family_id, student_id, exercise_id)
        REFERENCES study_exercise (family_id, student_id, id) ON DELETE CASCADE,
    -- Overriding a correction always needs the guardian's explanation.
    CHECK (decision = 'confirmed' OR comment_ciphertext IS NOT NULL)
);
CREATE INDEX IF NOT EXISTS idx_study_exercise_review_exercise
    ON study_exercise_review (family_id, exercise_id, created_at);
-- Audit trail: rows can be added or cascaded away, never rewritten (only ON DELETE SET NULL of the reviewer).
CREATE OR REPLACE FUNCTION study_exercise_review_append_only() RETURNS trigger AS $$
BEGIN
    IF NEW.reviewer_id IS NULL AND (NEW.id, NEW.family_id, NEW.student_id, NEW.exercise_id, NEW.decision,
        NEW.comment_ciphertext, NEW.created_at) IS NOT DISTINCT FROM (OLD.id, OLD.family_id, OLD.student_id,
        OLD.exercise_id, OLD.decision, OLD.comment_ciphertext, OLD.created_at) THEN
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'study_exercise_review is append-only';
END $$ LANGUAGE plpgsql;
DROP TRIGGER IF EXISTS trg_study_exercise_review_append_only ON study_exercise_review;
CREATE TRIGGER trg_study_exercise_review_append_only BEFORE UPDATE ON study_exercise_review
    FOR EACH ROW EXECUTE FUNCTION study_exercise_review_append_only();
