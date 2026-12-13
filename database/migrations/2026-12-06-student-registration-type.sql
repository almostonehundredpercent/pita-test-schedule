-- Academic classification belongs to a term registration and may change each term.
-- Existing registrations stay NULL until staff can confirm their correct classification.
ALTER TABLE student_registrations
  ADD COLUMN student_type ENUM('REGULAR','IRREGULAR','TRANSFEREE','RETURNEE') DEFAULT NULL AFTER section_id;
