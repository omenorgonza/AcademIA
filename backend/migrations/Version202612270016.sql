-- SPEC-029: formative practice only on topics the guardian marked as taught and validated.
-- Student answers and feedback are stored only as authenticated ciphertext; no grades.
ALTER TABLE study_topic ADD COLUMN IF NOT EXISTS validated_at TIMESTAMPTZ;
CREATE TABLE IF NOT EXISTS study_exercise (
    id UUID PRIMARY KEY,
    family_id UUID NOT NULL,
    subject_id UUID NOT NULL,
    topic_id UUID NOT NULL,
    student_id UUID NOT NULL,
    prompt VARCHAR(600) NOT NULL CHECK (length(trim(prompt)) > 0),
    hint VARCHAR(300) NOT NULL CHECK (length(trim(hint)) > 0),
    model VARCHAR(64) NOT NULL,
    answer_ciphertext TEXT CHECK (length(answer_ciphertext) BETWEEN 50 AND 20000),
    feedback_ciphertext TEXT CHECK (length(feedback_ciphertext) BETWEEN 50 AND 20000),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    answered_at TIMESTAMPTZ,
    -- NO ACTION (not CASCADE): deleting a used topic is refused; family deletion still cascades.
    CONSTRAINT fk_study_exercise_topic FOREIGN KEY (family_id, subject_id, topic_id)
        REFERENCES study_topic (family_id, subject_id, id),
    CONSTRAINT fk_study_exercise_enrollment FOREIGN KEY (family_id, subject_id, student_id)
        REFERENCES study_enrollment (family_id, subject_id, student_id) ON DELETE CASCADE,
    CHECK ((answered_at IS NULL AND answer_ciphertext IS NULL AND feedback_ciphertext IS NULL)
        OR (answered_at IS NOT NULL AND answer_ciphertext IS NOT NULL AND feedback_ciphertext IS NOT NULL))
);
CREATE INDEX IF NOT EXISTS idx_study_exercise_student ON study_exercise (family_id, student_id, created_at);
CREATE INDEX IF NOT EXISTS idx_study_exercise_topic ON study_exercise (family_id, topic_id);
-- Per-student daily cap of new exercises; no prompts, answers or names.
CREATE TABLE IF NOT EXISTS tutor_exercise_usage (
    family_id UUID NOT NULL,
    student_id UUID NOT NULL,
    usage_date DATE NOT NULL,
    request_count INTEGER NOT NULL DEFAULT 0 CHECK (request_count BETWEEN 0 AND 10),
    PRIMARY KEY (family_id, student_id, usage_date),
    FOREIGN KEY (family_id, student_id) REFERENCES student_profile (family_id, id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_tutor_exercise_usage_date ON tutor_exercise_usage (usage_date);
