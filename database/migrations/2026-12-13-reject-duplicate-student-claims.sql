ALTER TABLE public.student_account_claims
    DROP CONSTRAINT IF EXISTS student_account_claims_verification_status_check;

ALTER TABLE public.student_account_claims
    ADD CONSTRAINT student_account_claims_verification_status_check
    CHECK (verification_status IN ('UNVERIFIED', 'VERIFIED', 'REJECTED'));

UPDATE public.student_account_claims AS claim
SET verification_status = 'REJECTED',
    verified_at = COALESCE(claim.verified_at, CURRENT_TIMESTAMP)
WHERE claim.verification_status = 'UNVERIFIED'
  AND (
      EXISTS (
          SELECT 1
          FROM public.students AS student
          WHERE student.student_number = claim.student_number
            AND student.user_id IS NOT NULL
            AND student.user_id <> claim.user_id
      )
      OR EXISTS (
          SELECT 1
          FROM public.student_account_claims AS verified
          WHERE verified.student_number = claim.student_number
            AND verified.verification_status = 'VERIFIED'
            AND verified.user_id <> claim.user_id
      )
  );

UPDATE public.users AS account
SET status = 'INACTIVE',
    updated_at = CURRENT_TIMESTAMP
WHERE EXISTS (
    SELECT 1
    FROM public.student_account_claims AS claim
    WHERE claim.user_id = account.id
      AND claim.verification_status = 'REJECTED'
);

