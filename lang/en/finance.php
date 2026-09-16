<?php

declare(strict_types=1);

return [
    'rates_title' => 'Exchange rates',
    'rates_subtitle' => 'Rates used to convert money into :currency and between contract currencies. Every rate carries its source and date; nothing is converted without one.',
    'add_rate' => 'Add a rate',
    'add_rate_help' => '1 base currency = rate quote currency. Re-entering the same pair, date and source replaces that rate.',
    'rates_list' => 'Stored rates',
    'no_rates' => 'No rates stored yet.',
    'platform_rate' => 'Platform',
    'company_rate' => 'Company',
    'fields' => [
        'base' => 'Base',
        'quote' => 'Quote',
        'rate' => 'Rate',
        'rate_date' => 'Date',
        'source' => 'Source',
        'pair' => 'Pair',
        'scope' => 'Source of entry',
    ],
    'hints' => [
        'source' => 'e.g. TCMB, ECB, bank quote',
    ],
    'errors' => [
        'rate' => 'Enter a positive rate for two different known currencies.',
        'source' => 'State where the rate comes from.',
        'future_date' => 'The rate date cannot be in the future.',
        'platform_rate' => 'Platform rates cannot be deleted; add your own rate instead.',
    ],
    'flash' => [
        'rate_saved' => 'Rate saved.',
        'rate_deleted' => 'Rate deleted.',
    ],
];
