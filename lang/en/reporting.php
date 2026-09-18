<?php

declare(strict_types=1);

return [
    'executive' => [
        'title' => 'Executive view',
        'subtitle' => 'The whole portfolio in :currency: what is moving, what is at risk and what the finished operations made. Every figure comes from the screen that owns it.',
        'ask' => 'Ask for a reading',
        'reading_title' => 'Reading',
        'active' => 'Operations under way',
        'exceptions' => 'Open exceptions',
        'demurrage' => 'Demurrage against us',
        'on_demurrage' => ':count operation(s) on demurrage',
        'result' => 'Result, last 90 days',
        'completed' => 'from :count finished operation(s)',
        'time_bars' => 'Claim deadlines',
        'no_time_bars' => 'No open claim has a time bar.',
        'days_left' => ':days day(s)',
        'invoices' => 'Invoices waiting for a decision',
        'invoices_help' => ':amount received and not yet approved or rejected.',
        'no_invoices' => 'No received invoice is waiting.',
        'overbilled' => 'above our records',
        'facts_title' => 'The figures behind this',
        'facts_help' => 'Calculated deterministically. Ids marked in colour are the ones the reading cites.',
    ],
    'gaps' => [
        'no_bl_quantity' => 'No bill of lading quantity is recorded for the operations under way, so cargo in progress cannot be totalled.',
        'voyage_limit' => 'Only her :count most recent voyages are counted here.',
        'result_limit' => 'Only the 50 most recent finished operations are counted in the result.',
        'unconverted' => ':count amount(s) have no stored exchange rate and are left out of the totals.',
    ],
];
