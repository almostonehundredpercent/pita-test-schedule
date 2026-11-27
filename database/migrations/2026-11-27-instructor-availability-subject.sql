-- Apply after the migration that adds academic year and semester.
-- Existing availability keeps its current term and remains valid for any subject.
ALTER TABLE instructor_availability
  ADD COLUMN subject_id BIGINT(20) UNSIGNED DEFAULT NULL AFTER instructor_id,
  ADD KEY idx_availability_subject (subject_id),
  ADD CONSTRAINT fk_availability_subject
    FOREIGN KEY (subject_id) REFERENCES subjects (id) ON UPDATE CASCADE;
