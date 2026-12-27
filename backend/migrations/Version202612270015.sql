-- SPEC-026: editable and archivable catalog; activities may reference a topic of their subject.
ALTER TABLE study_course ADD COLUMN IF NOT EXISTS archived_at TIMESTAMPTZ;
ALTER TABLE study_subject ADD COLUMN IF NOT EXISTS archived_at TIMESTAMPTZ;
ALTER TABLE study_topic ADD COLUMN IF NOT EXISTS archived_at TIMESTAMPTZ;
ALTER TABLE study_activity ADD COLUMN IF NOT EXISTS topic_id UUID;
DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'uq_study_topic_subject') THEN
        ALTER TABLE study_topic ADD CONSTRAINT uq_study_topic_subject UNIQUE (family_id, subject_id, id);
    END IF;
    -- NO ACTION (not RESTRICT): family deletion cascades topics and activities in one statement.
    IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_study_activity_topic') THEN
        ALTER TABLE study_activity ADD CONSTRAINT fk_study_activity_topic
            FOREIGN KEY (family_id, subject_id, topic_id) REFERENCES study_topic (family_id, subject_id, id);
    END IF;
END $$;
CREATE INDEX IF NOT EXISTS idx_study_activity_topic
    ON study_activity (family_id, topic_id) WHERE topic_id IS NOT NULL;
