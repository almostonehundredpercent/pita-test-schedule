<?php
declare(strict_types=1);

require_once __DIR__ . '/../admin/registration_type_helper.php';

function registrationTypeExpect(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

registrationTypeExpect(normalizeRegistrationType('REGULAR') === 'REGULAR', 'Regular registrations should be accepted.');
registrationTypeExpect(normalizeRegistrationType('irregular') === 'IRREGULAR', 'Irregular registrations should be normalized.');
registrationTypeExpect(normalizeRegistrationType('something else') === null, 'Unknown registration types should be rejected.');

echo "registration type tests passed\n";
