<?php
declare(strict_types=1);

function validateScheduleAvailabilityPeriod(string $day, string $start, string $end, string $availability): ?string
{
    $days = ['MONDAY', 'TUESDAY', 'WEDNESDAY', 'THURSDAY', 'FRIDAY', 'SATURDAY', 'SUNDAY'];
    $types = ['AVAILABLE', 'UNAVAILABLE'];
    if (!in_array(strtoupper($day), $days, true)) {
        return 'Choose a valid day of the week.';
    }
    if (!in_array(strtoupper($availability), $types, true)) {
        return 'Choose whether the resource is available or unavailable.';
    }
    if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start)
        || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end)
        || $end <= $start) {
        return 'Enter a valid time range. The end time must be later than the start time.';
    }
    return null;
}

function scheduleAvailabilityWindowsOverlap(string $start, string $end, string $otherStart, string $otherEnd): bool
{
    return $start < $otherEnd && $end > $otherStart;
}

