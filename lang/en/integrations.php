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
    'screening' => [
        'title' => 'Sanctions screening',
        'help' => 'Checked against the list this installation is configured with. A match blocks nothing: it is recorded, shown here and raised as an exception on the operations this party is on.',
        'never' => 'Never screened.',
        'no_list' => 'No sanctions list is configured, so this system screens nothing. Set SANCTIONS_LIST_PATH to a CSV export to switch it on.',
        'screen' => 'Screen now',
        'again' => 'Screen again',
        'when' => ':provider, list version :version',
        'clear' => 'No match on list version :version.',
        'hit' => ':count match(es) found. Review them below.',
        'clear_reason' => 'Why this is not our party',
        'clear_hint' => 'Kept with the screening, so the decision can be reviewed later.',
        'clear_action' => 'Clear the match',
        'cleared' => 'Match cleared; the reason is on the record.',
        'cleared_by' => 'Cleared by :who',
        'not_a_hit' => 'There is nothing to clear on this screening.',
        'reasons' => [
            'exact_name' => 'the names are the same',
            'name_contained' => 'one name contains the other',
            'identifier' => 'the identifier matches',
        ],
    ],
    'screening_outcomes' => [
        'clear' => 'No match',
        'hit' => 'Match to review',
        'cleared' => 'Match cleared',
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
