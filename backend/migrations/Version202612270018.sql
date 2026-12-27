-- SPEC-032: who read academic data and when. Never content, queries, answers or notes.
CREATE TABLE IF NOT EXISTS academic_access_log (
    id BIGSERIAL PRIMARY KEY,
    family_id UUID NOT NULL REFERENCES family (id) ON DELETE CASCADE,
    -- NULL for family-wide reads (catalogue, activity list) and for the erasure record itself.
    student_id UUID,
    -- The account may be deleted or rotated later; the entry and its date are kept.
    actor_id UUID REFERENCES app_user (id) ON DELETE SET NULL,
    actor_role VARCHAR(8) NOT NULL CHECK (actor_role IN ('guardian', 'student')),
    resource VARCHAR(32) NOT NULL CHECK (resource ~ '^[a-z_]{1,32}$'),
    accessed_at TIMESTAMPTZ NOT NULL DEFAULT clock_timestamp(),
    -- Erasing the student profile erases its entries: no row keeps pointing at it.
    CONSTRAINT fk_academic_access_log_student FOREIGN KEY (family_id, student_id)
        REFERENCES student_profile (family_id, id) ON DELETE CASCADE
);
CREATE INDEX IF NOT EXISTS idx_academic_access_log_student
    ON academic_access_log (family_id, student_id, accessed_at);
CREATE INDEX IF NOT EXISTS idx_academic_access_log_date ON academic_access_log (accessed_at);
-- Entries can be added or cascaded away, never rewritten (only ON DELETE SET NULL of the actor).
CREATE OR REPLACE FUNCTION academic_access_log_append_only() RETURNS trigger AS $$
BEGIN
    IF NEW.actor_id IS NULL AND (NEW.id, NEW.family_id, NEW.student_id, NEW.actor_role, NEW.resource,
        NEW.accessed_at) IS NOT DISTINCT FROM (OLD.id, OLD.family_id, OLD.student_id, OLD.actor_role,
        OLD.resource, OLD.accessed_at) THEN
        RETURN NEW;
    END IF;
    RAISE EXCEPTION 'academic_access_log is append-only';
END $$ LANGUAGE plpgsql;
DROP TRIGGER IF EXISTS trg_academic_access_log_append_only ON academic_access_log;
CREATE TRIGGER trg_academic_access_log_append_only BEFORE UPDATE ON academic_access_log
    FOR EACH ROW EXECUTE FUNCTION academic_access_log_append_only();
