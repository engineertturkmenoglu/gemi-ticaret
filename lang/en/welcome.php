<?php

declare(strict_types=1);

return [
    'title' => 'Operations intelligence for bulk and general cargo',
    'nav' => [
        'features' => 'Features',
        'flow' => 'How it works',
        'trust' => 'Trust',
        'login' => 'Sign in',
        'register' => 'Create account',
    ],
    'hero' => [
        'eyebrow' => 'From ship to site, end to end',
        'title' => 'Every tonne, every hour and every dollar reconciled.',
        'lede' => 'CargoFlow follows your cargo from the bill of lading to the last truck at the site; it finds the loss, the demurrage and the overbilled invoice, and puts the money to recover in front of you before the time bar does.',
        'primary' => 'Create a free account',
        'secondary' => 'Sign in',
        'note' => 'Nothing to install · English and Turkish · Every company\'s data kept apart',
    ],
    'sample' => [
        'label' => 'Sample view',
        'vessel' => 'MV Aurora',
        'route' => 'Taranto → Iskenderun',
        'status' => 'Discharging',
        'discharged' => 'discharged',
        'rate' => 'Last 24 h',
        'demurrage' => 'Demurrage',
        'variance' => 'Truck → site variance',
        'trucks' => 'trucks on the road',
    ],
    'stats' => [
        'reconcile' => ['value' => '3-way', 'label' => 'bill of lading ≈ draft survey ≈ weighbridge'],
        'laytime' => ['value' => 'To the minute', 'label' => 'laytime and demurrage'],
        'audit' => ['value' => 'Hash-chained', 'label' => 'audit log nobody can rewrite'],
        'offline' => ['value' => 'Offline', 'label' => 'weighbridge tickets on a phone in the field'],
    ],
    'features' => [
        'title' => 'See every place money leaks, on one screen',
        'lede' => 'Figures are calculated by deterministic services; each opens down to its evidence and carries a confidence label.',
        'items' => [
            'reconciliation' => ['title' => 'Quantity reconciliation', 'body' => 'Compares bill of lading, draft surveys and weighbridge totals; corrects moisture to dry tonnes and prices any variance beyond tolerance.'],
            'laytime' => ['title' => 'Laytime and demurrage', 'body' => 'Counted from the statement of facts with SHINC/SHEX, holidays, stoppages and "once on demurrage"; every override visible with its reason.'],
            'claims' => ['title' => 'Claims and time bars', 'body' => 'One click from an exception to an evidence pack, a draft claim letter and a time-bar countdown; followed from detected to recovered.'],
            'field' => ['title' => 'Field and weighbridge', 'body' => 'A phone screen that works offline, location and editing checks on ticket photos, spreadsheet import; the same ticket never counts twice.'],
            'finance' => ['title' => 'P&L and currency', 'body' => 'Every line in its own currency at the rate of its day; overbilling caught against the tariff, the FX effect on a line of its own.'],
            'ai' => ['title' => 'AI proposes, you confirm', 'body' => 'Reads terms from contracts and events from documents, explains an operation in plain words; never calculates, never changes anything unconfirmed.'],
        ],
    ],
    'flow' => [
        'title' => 'One chain from ship to P&L',
        'lede' => 'Each step rests on the evidence of the one before; where the chain breaks, the system tells you.',
        'steps' => [
            'vessel' => ['title' => 'Vessel', 'body' => 'Bill of lading, load survey, AIS position'],
            'port' => ['title' => 'Port', 'body' => 'Statement of facts, NOR, laytime'],
            'truck' => ['title' => 'Truck', 'body' => 'Port weighbridge, ticket photo'],
            'site' => ['title' => 'Site', 'body' => 'Arrival weighbridge, loss, tolerance'],
            'invoice' => ['title' => 'Invoice', 'body' => 'Tariff check, provisional and final'],
            'pnl' => ['title' => 'P&L', 'body' => 'Result, margin, FX effect, claims'],
        ],
    ],
    'trust' => [
        'title' => 'Enterprise security from day one',
        'items' => [
            'tenancy' => 'Every company\'s data is kept apart; no path leads to another company\'s record.',
            'audit' => 'Every change is hash-chained; a back-dated correction shows.',
            'roles' => 'Access follows permissions, not role names; money is shown only to finance.',
            'kvkk' => 'Driver ID numbers are kept only as keyed hashes; GDPR/KVKK ready.',
        ],
    ],
    'cta' => [
        'title' => 'Open your first operation today',
        'lede' => 'Create your company account, invite your team, add your first ship.',
    ],
    'footer' => 'Cargo operations, reconciled end to end.',
    'panel' => [
        'headline' => 'Every tonne, every hour and every dollar reconciled.',
        'lede' => 'Follow the cargo from the bill of lading to the last truck; catch the loss, the demurrage and the overbilled invoice before the time bar does.',
        'points' => [
            'reconcile' => 'Three-way quantity reconciliation',
            'laytime' => 'Laytime to the minute',
            'claims' => 'Claims tracked to their time bar',
        ],
        'secure' => 'Company data kept apart · Hash-chained audit log · Two-factor sign-in',
        'home' => 'Home',
    ],
];
