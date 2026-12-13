<?php
declare(strict_types=1);

function normalizeRegistrationType(string $type): ?string
{
    $normalized = strtoupper(trim($type));
    return in_array($normalized, ['REGULAR', 'IRREGULAR', 'TRANSFEREE', 'RETURNEE'], true)
        ? $normalized
        : null;
}

