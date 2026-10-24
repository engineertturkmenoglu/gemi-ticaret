<?php

declare(strict_types=1);

// The owner's Monday letter.
return [
    'subject' => ':company · the week of :from – :to',
    'greeting' => 'Good morning, :name',
    'intro' => 'Here is how :company did from :from to :to, what is under way this morning and what needs someone this week.',
    'sections' => [
        'week' => 'Last week',
        'under_way' => 'Under way now',
        'attention' => 'Needs attention',
    ],
    'figure' => 'Figure',
    'this_week' => 'Last week',
    'week_before' => 'Week before',
    'change' => 'Change',
    'completed' => 'Operations finished',
    'delivered' => 'Cargo delivered to site',
    'trips' => 'Truck trips',
    'finished_intro' => 'Finished last week (:count):',
    'result_line' => 'result :result (:margin)',
    'result' => 'Result of the operations finished last week',
    'demurrage' => 'Demurrage running against us',
    'on_demurrage' => '{1} :count operation on demurrage|[2,*] :count operations on demurrage',
    'none_under_way' => 'No ship is in port or discharging right now.',
    'progress' => ':pct % discharged',
    'completion' => 'expected to finish :time',
    'behind' => 'below the rate the contract requires',
    'exceptions' => '{0} No open exceptions.|{1} :count open exception|[2,*] :count open exceptions',
    'time_bar' => 'time bar :date, :days day(s) left',
    'time_bar_missed' => 'time bar missed :days day(s) ago',
    'invoices' => '{1} :count received invoice is waiting for a decision.|[2,*] :count received invoices are waiting for a decision.',
    'open' => 'Open the dashboard',
    'why' => 'You receive this every Monday because you hold the executive view of :company. Every figure is read from the same records as the screens.',
];
