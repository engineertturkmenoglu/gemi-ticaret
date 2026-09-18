<?php

declare(strict_types=1);

return [
    'rates' => [
        'title' => 'Rate feed',
        'help' => 'Published rates are pulled in daily and stored with the source and date they were published under. A rate you enter yourself for the same day and source still wins.',
        'off' => 'No rate feed is configured, so rates are entered by hand. Set EXCHANGE_RATE_FEED to switch one on.',
        'on' => 'Pulling daily rates from :provider.',
        'date' => 'Fetch the rates of',
        'sync' => 'Fetch now',
        'synced' => ':count rate(s) stored for :date.',
        'items' => ':count rate(s)',
    ],
    'outcomes' => [
        'succeeded' => 'Fetched',
        'empty' => 'Nothing published',
        'failed' => 'Failed',
        'skipped' => 'Not configured',
    ],
    'errors' => [
        'not_configured' => 'No provider is configured for this (:detail).',
        'transport' => 'The provider could not be reached: :detail',
        'unreadable' => 'The provider answered with something this system could not read: :detail',
    ],
];
