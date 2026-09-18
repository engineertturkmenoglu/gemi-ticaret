<?php

declare(strict_types=1);

return [
    'title' => 'Dashboard',
    'greeting' => 'Hello, :name',
    'period_range' => ':from – :to',
    'periods' => [
        'month' => 'This month',
        'quarter' => 'This quarter',
        'year' => 'This year',
        '12m' => 'Last 12 months',
    ],
    'pulse' => [
        'completed' => 'Operations finished',
        'active' => 'Under way now',
        'upcoming' => ':count waiting to start',
        'delivered' => 'Delivered to site',
        'trips' => 'Truck trips',
        'vs_previous' => 'vs the period before',
        'no_comparison' => 'nothing to compare with',
    ],
    'chart' => [
        'title' => 'The last twelve months',
        'help' => 'Cargo delivered to the destination each month, with the number of operations finished above it.',
        'completed' => ':count finished',
        'legend' => 'Bars: cargo delivered · Figures above: operations finished that month.',
        'empty' => 'Nothing has been delivered yet, so there is no history to draw.',
    ],
    'watch' => [
        'title' => 'Open right now',
        'exceptions' => 'Open exceptions',
        'claims' => 'Open claims',
        'time_bars' => 'Time bars within 14 days',
        'invoices' => 'Invoices awaiting a decision',
        'claimed' => 'Claimed and not settled',
        'invoiced' => 'Received and not approved',
        'result' => 'Result of the period',
    ],
    'attention' => [
        'title' => 'Requires attention',
        'none' => 'Nothing requires attention right now.',
        'no_operations' => 'No operations are being tracked yet, so there are no operational exceptions.',
        'two_factor' => 'Two-factor authentication is not enabled on your account.',
        'two_factor_action' => 'Enable now',
    ],
    'company' => [
        'title' => 'Company workspace',
        'locale' => 'Default language',
        'timezone' => 'Default time zone',
        'currency' => 'Reporting currency',
        'units' => 'Display units',
    ],
];
