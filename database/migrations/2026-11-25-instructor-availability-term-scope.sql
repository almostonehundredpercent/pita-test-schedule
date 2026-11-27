-- One-time migration for databases created before availability was term-scoped.
-- Keep legacy periods unassigned until an admin enters availability for a term.

ALTER TABLE instructor_availability
  ADD COLUMN academic_year_id BIGINT(20) UNSIGNED DEFAULT NULL AFTER id,
  ADD COLUMN semester_id BIGINT(20) UNSIGNED DEFAULT NULL AFTER academic_year_id,
  ADD KEY idx_availability_year (academic_year_id),
  ADD KEY idx_availability_semester (semester_id),
  ADD KEY idx_availability_term (instructor_id, academic_year_id, semester_id, day_of_week),
  ADD CONSTRAINT fk_availability_academic_year
    FOREIGN KEY (academic_year_id) REFERENCES academic_years (id) ON UPDATE CASCADE,
  ADD CONSTRAINT fk_availability_semester
    FOREIGN KEY (semester_id) REFERENCES semesters (id) ON UPDATE CASCADE;
