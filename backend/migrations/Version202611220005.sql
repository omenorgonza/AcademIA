-- SPEC-018: multi-tenant curriculum for synthetic academic pilots.
CREATE TABLE IF NOT EXISTS study_course (
    id UUID NOT NULL,
    family_id UUID NOT NULL REFERENCES family(id) ON DELETE CASCADE,
    name VARCHAR(80) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE (family_id, id),
    CHECK (length(trim(name)) > 0)
);
CREATE TABLE IF NOT EXISTS study_subject (
    id UUID NOT NULL,
    family_id UUID NOT NULL,
    course_id UUID NOT NULL,
    name VARCHAR(80) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE (family_id, id),
    FOREIGN KEY (family_id, course_id) REFERENCES study_course(family_id, id) ON DELETE CASCADE,
    CHECK (length(trim(name)) > 0)
);
CREATE TABLE IF NOT EXISTS study_topic (
    id UUID NOT NULL,
    family_id UUID NOT NULL,
    subject_id UUID NOT NULL,
    name VARCHAR(80) NOT NULL,
    PRIMARY KEY (id),
    UNIQUE (family_id, id),
    FOREIGN KEY (family_id, subject_id) REFERENCES study_subject(family_id, id) ON DELETE CASCADE,
    CHECK (length(trim(name)) > 0)
);
CREATE TABLE IF NOT EXISTS study_enrollment (
    family_id UUID NOT NULL,
    subject_id UUID NOT NULL,
    student_id UUID NOT NULL,
    PRIMARY KEY (family_id, subject_id, student_id),
    FOREIGN KEY (family_id, subject_id) REFERENCES study_subject(family_id, id) ON DELETE CASCADE,
    FOREIGN KEY (family_id, student_id) REFERENCES student_profile(family_id, id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_study_course_family ON study_course (family_id);
CREATE INDEX IF NOT EXISTS idx_study_subject_course ON study_subject (family_id, course_id);
CREATE INDEX IF NOT EXISTS idx_study_topic_subject ON study_topic (family_id, subject_id);
CREATE INDEX IF NOT EXISTS idx_study_enrollment_student ON study_enrollment (family_id, student_id);
