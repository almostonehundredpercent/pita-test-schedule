<?php
declare(strict_types=1);

function normalizeRoomCode(string $value): string
{
    $code = strtoupper(trim($value));

    if (preg_match('/^R(\d{3})$/', $code, $matches) === 1) {
        return $matches[1];
    }

    return match ($code) {
        'LAB01', 'LAB-01', 'LAB 01' => 'LAB A',
        'LAB02', 'LAB-02', 'LAB 02' => 'LAB B',
        default => $code
    };
}
