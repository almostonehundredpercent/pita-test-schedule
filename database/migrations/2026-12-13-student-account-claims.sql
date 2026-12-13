CREATE TABLE IF NOT EXISTS public.student_account_claims (
    user_id bigint PRIMARY KEY,
    student_number varchar(50) NOT NULL CHECK (student_number ~ '^[0-9]{2}-[0-9]{4}$'),
    email varchar(150) DEFAULT NULL,
    contact_number varchar(30) DEFAULT NULL,
    verification_status varchar(20) NOT NULL DEFAULT 'UNVERIFIED'
        CHECK (verification_status IN ('UNVERIFIED', 'VERIFIED')),
    created_at timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
    verified_at timestamp DEFAULT NULL,
    CONSTRAINT fk_student_account_claim_user
        FOREIGN KEY (user_id) REFERENCES public.users(id) ON DELETE CASCADE
);

CREATE INDEX IF NOT EXISTS idx_student_account_claim_number
    ON public.student_account_claims (student_number);
