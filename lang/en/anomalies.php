<?php

declare(strict_types=1);

return [
    'title' => 'Exceptions',
    'open' => 'Exceptions',
    'subtitle' => 'Deterministic checks on trips, figures, photos, contracts and reconciliation. Resolved automatically when the condition disappears.',
    'detect' => 'Check now',
    'active' => 'Open & acknowledged',
    'all' => 'All',
    'none' => 'No exceptions match these filters.',
    'detected' => 'first detected :first, last :last',
    'open_trip' => 'trip',
    'changed_by' => ':name, :time',
    'fields' => [
        'status' => 'Status',
        'severity' => 'Severity',
        'rule' => 'Check',
        'reason' => 'Why is this not a problem?',
    ],
    'severities' => [
        'low' => 'Low',
        'medium' => 'Medium',
        'high' => 'High',
        'critical' => 'Critical',
    ],
    'statuses' => [
        'open' => 'Open',
        'acknowledged' => 'Acknowledged',
        'dismissed' => 'Dismissed',
        'resolved' => 'Resolved',
    ],
    'actions' => [
        'open' => 'Reopen',
        'acknowledged' => 'Acknowledge',
        'dismissed' => 'Dismiss',
    ],
    'rules' => [
        'claim_time_bar_approaching' => [
            'title' => 'Claim time bar approaching',
            'detail' => 'Claim :reference (:title) must be submitted by :time_bar — :days_count days left.',
        ],
        'claim_time_bar_missed' => [
            'title' => 'Claim time bar missed',
            'detail' => 'Claim :reference (:title) was not submitted by :time_bar (:days_count days ago).',
        ],
        'claim_time_bar_unknown' => [
            'title' => 'Demurrage claim without time bar',
            'detail' => 'Claim :reference (:title) has no time bar date: set it from the contract.',
        ],
        'sanctions_hit' => [
            'title' => 'A party on this operation matched a sanctions list',
            'detail' => ':name matched :matches entry/entries on :list (list version :version). Nothing is blocked: review the match and clear it with a reason, or stop the business.',
        ],
        'invoice_overbilling' => [
            'title' => 'Invoice above what the records support',
            'detail' => 'Invoice :invoice from :counterparty bills :billed for :category against an expected :expected (:variance_pct %).',
        ],
        'claim_after_time_bar' => [
            'title' => 'Claim received after its time bar',
            'detail' => 'Claim :reference (:title) was received after the time bar of :time_bar and can be rejected.',
        ],
        'leg_shortage' => [
            'title' => 'Trip shortage beyond tolerance',
            'detail' => ':vehicle (trip #:sequence) delivered :variance_kg kg (:variance_pct %) against the port weight; allowed :allowed_kg kg.',
        ],
        'leg_gain' => [
            'title' => 'Trip gain beyond tolerance',
            'detail' => ':vehicle (trip #:sequence) arrived :variance_kg kg heavier (:variance_pct %) than weighed at the port; allowed :allowed_kg kg.',
        ],
        'overdue_in_transit' => [
            'title' => 'Truck overdue in transit',
            'detail' => ':vehicle (trip #:sequence) left :elapsed_hours h ago; trips of this operation normally arrive within :threshold_hours h.',
        ],
        'unregistered_vehicle' => [
            'title' => 'Vehicle not in the fleet register',
            'detail' => ':vehicle (trip #:sequence) is not registered with a carrier.',
        ],
        'photo_evidence_review' => [
            'title' => 'Ticket photo needs review',
            'detail' => ':vehicle (trip #:sequence): :flags.',
        ],
        'duplicate_ticket' => [
            'title' => 'Ticket number used twice',
            'detail' => 'Ticket :ticket on :vehicle (trip #:sequence) was already used by :first_vehicle (trip #:first_sequence).',
        ],
        'over_capacity' => [
            'title' => 'Load above vehicle capacity',
            'detail' => ':vehicle (trip #:sequence) carried :net_kg kg; registered capacity :capacity_kg kg.',
        ],
        'deadfreight' => [
            'title' => 'Loaded below contract minimum (deadfreight)',
            'detail' => 'Contract :contract: loaded :loaded_qty, minimum :minimum_qty of :contracted_qty (:shortfall_pct % short).',
        ],
        'reconciliation_outside_tolerance' => [
            'title' => 'Reconciliation outside tolerance',
            'detail' => ':comparison (:stage): :variance_pct %.',
        ],
    ],
    'errors' => [
        'reason_required' => 'Please give a reason (at least 5 characters).',
        'transition' => 'This change of status is not possible.',
    ],
    'flash' => [
        'detected' => 'Checked: :active open, :created new, :reopened reopened, :resolved resolved.',
        'triaged' => 'Status updated.',
    ],
];
