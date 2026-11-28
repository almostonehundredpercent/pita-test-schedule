-- Catalog entries from the supplied timetable screenshots, with repeated blocks omitted.
-- GE Elec 3 has different titles in BSIT and BSBA. Qualify the BSBA catalog entry.
BEGIN;

CREATE TEMP TABLE confirmed_subject_catalog ON COMMIT DROP AS
SELECT * FROM (VALUES
    ('BUSLAW 2', 'Law on Business Organizations'),
    ('BUSLAW 3', 'Law on Sales, Agencies &…'),
    ('CBME 2', 'Strategic Management'),
    ('CC 2', 'Law on Obligations, Contracts, Sales & Other Business Contracts'),
    ('CC 3', 'Human Resource Management'),
    ('CC 5', 'Good Governance & Social…'),
    ('CC 6', 'International Business & Trade'),
    ('CCE 1', 'Computer Programming'),
    ('CCE 2', 'Engineering Math for EE'),
    ('CCE 3', 'Fundamentals of Deformable…'),
    ('CCE 4', 'Electronic Circuits: Devices &…'),
    ('CCE 5', 'Basic Thermodynamics'),
    ('CCE 6', 'Electromagnetics'),
    ('CCE 10', 'Microprocessor Systems'),
    ('CCE 11', 'Basic Occupational Safety &…'),
    ('CCE 12', 'Fluid Mechanics'),
    ('CCE 13', 'Environmental Science &…'),
    ('COMP 2', 'Computer Application 2'),
    ('Educ 4', 'Teaching Science in Elementary'),
    ('Educ 5', 'Teaching Math in the Intermediate…'),
    ('Educ 6', 'Teaching Social Studies in…'),
    ('Educ 14', 'Pagtuturo sa Filipino sa…'),
    ('Educ 15', 'Good Manners & Right Conduct'),
    ('Educ 16', 'Teaching PE & Health in the…'),
    ('Educ 17', 'Teaching English in the…'),
    ('Educ 18', 'Edukasyong Pantahanan at…'),
    ('Educ 19', 'Research in Education'),
    ('EE 2', 'Electrical Circuits 2'),
    ('EE 5', 'Electrical Apparatus & Devices'),
    ('EE 6', 'Electrical Machines 2'),
    ('EE 7', 'EE Law, Codes & Professional…'),
    ('EE 8', 'Feedback Control Systems'),
    ('EE 9', 'On-the-Job Training (240 hours)'),
    ('EE 14', 'Power System Analysis'),
    ('EE 15', 'Fundamentals of Power Plant Eng…'),
    ('EE 16', 'Distribution Systems & Substation…'),
    ('EE 17', 'Seminars/Colloquia'),
    ('EE Elec 2', 'EE Elective 2'),
    ('Elective 1', 'Teaching Multi-Grade Classes'),
    ('Eng''g Science', 'Physics for Engineers'),
    ('GE 5', 'Readings in Philippine History'),
    ('GE 6', 'Ethics'),
    ('GE 7', 'Contemporary World'),
    ('GE 8', 'Art Appreciation'),
    ('GE Elec 2', 'Gender & Society'),
    ('GE Elec 3', 'The Entrepreneurial Mind'),
    ('GE Elec 3 (BSBA)', 'Arts & Humanities'),
    ('IT 8', 'Information Management 1'),
    ('IT 9', 'Fundamentals of Database Systems'),
    ('IT 10', 'Networking 1'),
    ('IT 17', 'Platform Technologies'),
    ('IT 18', 'Social & Professional Issues'),
    ('IT 19', 'Event-Driven Programming'),
    ('IT 20', 'Systems Integration & Architecture'),
    ('IT 21', 'Information Assurance & Security 1'),
    ('IT Elec 3', 'Computer Graphics & Animation'),
    ('Math 2', 'Calculus 2'),
    ('MM Elective', 'Consumer Behavior'),
    ('MM Major 2', 'Marketing Research'),
    ('MM Major 5', 'Principles of Advertising &…'),
    ('MM Major 6', 'Retail Marketing'),
    ('NSTP 2', 'CWTS'),
    ('PATHFit 2', 'Exercise-Based Fitness Activities'),
    ('PATHFit 4', 'Dance'),
    ('PERSEN 1', 'Personal Enhancement 1'),
    ('PERSEN 2', 'Personal Enhancement 2'),
    ('PERSEN 3', 'Personal Enhancement 3'),
    ('Prof Ed 3', 'Facilitating Learner-Centered Teach…'),
    ('Prof Ed 4', 'Technology for Teaching & Learning'),
    ('Prof Ed 6', 'Building & Enhancing New…'),
    ('Prof Ed 7', 'Foundations of Special & Inclusive…'),
    ('Prof Ed 8', 'Assessment of Learning 2'),
    ('Prof Ed 10', 'The Teacher and the Community…'),
    ('Research 1', 'Research Methods'),
    ('Research 2', 'Research Project/Capstone'),
    ('Speech 1', 'Speech & Advanced Grammar')
) AS source(subject_code, subject_name);

INSERT INTO public.subjects (subject_code, subject_name)
SELECT source.subject_code, source.subject_name
FROM confirmed_subject_catalog AS source
WHERE NOT EXISTS (
    SELECT 1
    FROM public.subjects AS existing
    WHERE lower(btrim(existing.subject_code)) = lower(source.subject_code)
)
ON CONFLICT (subject_code) DO NOTHING;

-- Fill zero-hour catalog placeholders while preserving configured workloads.
-- Keep the lecture room type as recorded. A positive lab workload adds a lab meeting.
UPDATE public.subjects AS subject
SET lecture_hours = 1,
    laboratory_hours = CASE
        WHEN upper(btrim(subject.room_type)) LIKE '%LAB%'
          OR upper(btrim(subject.subject_code)) IN (
              'CCE 1', 'CCE 4', 'CCE 10', 'COMP 2', 'EE 2', 'EE 6',
              'IT 8', 'IT 9', 'IT 10', 'IT 19', 'IT ELEC 3'
          ) THEN 1
        ELSE 0
    END
FROM confirmed_subject_catalog AS source
WHERE lower(btrim(subject.subject_code)) = lower(source.subject_code)
  AND subject.status = 'ACTIVE'
  AND COALESCE(subject.lecture_hours, 0) = 0
  AND COALESCE(subject.laboratory_hours, 0) = 0
  AND upper(btrim(subject.subject_code)) <> 'EE 9';

COMMIT;
