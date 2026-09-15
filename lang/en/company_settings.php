<?php

declare(strict_types=1);

return [
    'title' => 'Company settings',
    'saved' => 'Company settings saved.',
    'sections' => [
        'identity' => 'Company',
        'regional' => 'Language & time',
        'regional_help' => 'Defaults for members who have not set their own preference. Times are always stored in UTC.',
        'figures' => 'Currency & units',
        'figures_help' => 'How figures are displayed. Stored amounts keep their original currency and quantities are stored in base units, so changing these never alters recorded data.',
    ],
    'fields' => [
        'name' => 'Company name',
        'country_code' => 'Country',
        'default_locale' => 'Default language',
        'default_timezone' => 'Default time zone',
        'reporting_currency' => 'Reporting currency',
        'mass_unit' => 'Mass display unit',
        'volume_unit' => 'Volume display unit',
    ],
    'hints' => [
        'default_locale' => 'Members can override this in their profile.',
        'default_timezone' => 'Port events are always shown in the port time zone.',
        'reporting_currency' => 'Cross-currency totals always show the exchange rate, source and date used.',
    ],
];
