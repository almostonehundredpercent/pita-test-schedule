<?php
declare(strict_types=1);

require_once __DIR__ . '/../admin/schedule_availability_helper.php';

function availabilityExpect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

availabilityExpect(validateScheduleAvailabilityPeriod('MONDAY', '09:00', '10:00', 'AVAILABLE') === null, 'A valid one-hour room window should be accepted.');
availabilityExpect(validateScheduleAvailabilityPeriod('FUNDAY', '09:00', '10:00', 'AVAILABLE') !== null, 'Unknown weekdays must be rejected.');
availabilityExpect(validateScheduleAvailabilityPeriod('MONDAY', '10:00', '10:00', 'AVAILABLE') !== null, 'Zero-length windows must be rejected.');
availabilityExpect(validateScheduleAvailabilityPeriod('MONDAY', '10:00', '09:00', 'AVAILABLE') !== null, 'Reversed windows must be rejected.');
availabilityExpect(validateScheduleAvailabilityPeriod('MONDAY', '09:00', '10:00', 'MAYBE') !== null, 'Unknown availability values must be rejected.');
availabilityExpect(scheduleAvailabilityWindowsOverlap('09:00', '10:00', '10:00', '11:00') === false, 'Adjacent windows should not overlap.');
availabilityExpect(scheduleAvailabilityWindowsOverlap('09:00', '10:01', '10:00', '11:00') === true, 'Overlapping windows should be rejected.');

echo "schedule availability validation tests passed\n";
