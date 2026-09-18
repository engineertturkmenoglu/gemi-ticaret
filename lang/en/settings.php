<?php

declare(strict_types=1);

return [
    'hub' => [
        'title' => 'Settings',
        'subtitle' => 'Everything that is configured rather than operated — your account, the company, its reference data, the connections it may use, and the record of what changed.',
        'empty' => 'Nothing here is yours to configure.',
    ],
    'groups' => [
        'company' => 'You and the company',
        'reference' => 'Reference data',
        'integrations' => 'Connections',
        'trust' => 'Trust',
    ],
    'sections' => [
        'profile' => ['label' => 'Profile & security', 'help' => 'Your name, language, time zone, password and two-factor authentication.'],
        'company' => ['label' => 'Company settings', 'help' => 'Reporting currency, default language, time zone and display units.'],
        'members' => ['label' => 'Members', 'help' => 'Who has access, what they may do, and invitations waiting to be accepted.'],
        'roles' => ['label' => 'Roles & permissions', 'help' => 'What each role may see and do; permissions are by right, never by role name.'],
        'exchange_rates' => ['label' => 'Exchange rates', 'help' => 'The stored rates every conversion uses, and the daily central-bank feed.'],
        'sof_event_types' => ['label' => 'Statement of facts events', 'help' => 'The events a port call can record and which ones count as laytime.'],
        'inbound_mail' => ['label' => 'Documents by e-mail', 'help' => 'The address that files attachments against an operation, and what arrived.'],
        'erp_exports' => ['label' => 'Accounting export', 'help' => 'Settled invoices and costs as a signed batch, each record leaving exactly once.'],
        'ai' => ['label' => 'AI', 'help' => 'Whether AI is switched on, what it has been used for and what it cost.'],
        'audit' => ['label' => 'Audit log', 'help' => 'Every state change, hash-chained, with the command that proves it was not edited.'],
    ],
];
