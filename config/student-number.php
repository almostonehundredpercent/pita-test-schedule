<?php
declare(strict_types=1);

function normalizeStudentNumber(string $value): string
{
    $value = trim($value);

    if (preg_match('/^\d{6}$/', $value) === 1) {
        return substr($value, 0, 2) . '-' . substr($value, 2, 4);
    }

    if (preg_match('/^\d{4}-\d{4}$/', $value) === 1) {
        return substr($value, 2, 2) . '-' . substr($value, 5, 4);
    }

    return $value;
}

function hasValidStudentNumberFormat(string $value): bool
{
    return preg_match('/^\d{2}-\d{4}$/', $value) === 1;
}
