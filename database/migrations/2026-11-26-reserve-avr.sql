-- Keep AVR in the building inventory and reserve it for assemblies and events.
BEGIN;

UPDATE public.rooms
SET status = 'UNAVAILABLE'
WHERE UPPER(BTRIM(room_code)) = 'AVR' AND status <> 'UNAVAILABLE';

ALTER TABLE public.rooms DROP CONSTRAINT IF EXISTS rooms_avr_reserved;
ALTER TABLE public.rooms ADD CONSTRAINT rooms_avr_reserved
    CHECK (UPPER(BTRIM(room_code)) <> 'AVR' OR status = 'UNAVAILABLE');

CREATE OR REPLACE FUNCTION public.reject_avr_class_assignment()
RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP = 'UPDATE' THEN
        IF NEW.room_id = OLD.room_id AND (NEW.status = OLD.status OR NEW.status = 'REJECTED') THEN
            RETURN NEW;
        END IF;
    END IF;
    IF EXISTS (
        SELECT 1 FROM public.rooms r
        WHERE r.id = NEW.room_id AND UPPER(BTRIM(r.room_code)) = 'AVR'
    ) THEN
        RAISE EXCEPTION 'The AVR is reserved for assemblies and events. Choose a classroom or lab.';
    END IF;
    RETURN NEW;
END;
$$;

DROP TRIGGER IF EXISTS schedules_reject_avr ON public.schedules;
CREATE TRIGGER schedules_reject_avr
    BEFORE INSERT OR UPDATE OF room_id, status ON public.schedules
    FOR EACH ROW EXECUTE FUNCTION public.reject_avr_class_assignment();

DO $$
DECLARE
    assigned integer;
BEGIN
    SELECT count(*) INTO assigned
    FROM public.schedules s JOIN public.rooms r ON r.id = s.room_id
    WHERE UPPER(BTRIM(r.room_code)) = 'AVR' AND s.status <> 'REJECTED';
    RAISE NOTICE '[avr-reservation] existing class meetings assigned to AVR: %', assigned;
END
$$;

COMMIT;
