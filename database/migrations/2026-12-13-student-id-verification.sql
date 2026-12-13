ALTER TABLE public.students
    ADD COLUMN IF NOT EXISTS id_card_verified_at timestamp DEFAULT NULL;
