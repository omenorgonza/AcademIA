-- SPEC-019. Academic activities only for synthetic demo enrollments.
CREATE TABLE IF NOT EXISTS study_activity (
    id UUID PRIMARY KEY,
    family_id UUID NOT NULL REFERENCES family(id) ON DELETE CASCADE,
    subject_id UUID NOT NULL,
    student_id UUID NOT NULL,
    kind TEXT NOT NULL CHECK (kind IN ('assignment', 'exam')),
    title VARCHAR(100) NOT NULL CHECK (length(trim(title)) > 0),
    due_date DATE NOT NULL CHECK (due_date >= DATE '2020-01-01' AND due_date <= DATE '2100-12-31'),
    status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending', 'completed')),
    created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
    completed_at TIMESTAMPTZ,
    FOREIGN KEY (family_id, subject_id, student_id)
        REFERENCES study_enrollment(family_id, subject_id, student_id) ON DELETE CASCADE,
    UNIQUE (family_id, id),
    CHECK ((status = 'pending' AND completed_at IS NULL) OR
           (status = 'completed' AND completed_at IS NOT NULL))
);
CREATE INDEX IF NOT EXISTS idx_study_activity_family_date
    ON study_activity (family_id, due_date, id);
CREATE INDEX IF NOT EXISTS idx_study_activity_student_date
    ON study_activity (family_id, student_id, due_date);
