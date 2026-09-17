<?php

declare(strict_types=1);

return [
    'settings_title' => 'AI',
    'settings_subtitle' => 'Which provider answers, what it has been used for, and what it has cost. AI proposes; people confirm. Every figure you are billed or blamed for is calculated by code, not by a model.',
    'status_title' => 'Provider',
    'usage_title' => 'Use this month',
    'usage_since' => 'Since :date, in the company time zone.',
    'log_title' => 'Recent calls',
    'log_help' => 'Prompts and answers are not stored here: this is a record of use, not a transcript.',
    'no_usage' => 'No AI call has been made yet.',
    'test' => 'Test the connection',
    'test_help' => 'Sends a fixed greeting with no operation data in it.',
    'disabled_help' => 'AI is switched off. Every screen works without it; the features that would use it say so instead of guessing.',
    'state' => [
        'on' => 'Ready',
        'off' => 'Switched off',
    ],
    'fields' => [
        'state' => 'State',
        'provider' => 'Provider',
        'model' => 'Model',
        'spent' => 'Spent this month',
        'purpose' => 'Used for',
        'calls' => 'Calls',
        'failed' => 'Failed',
        'tokens' => 'Tokens',
        'cost' => 'Cost (USD)',
        'when' => 'When',
        'who' => 'Asked by',
        'latency' => 'Took',
        'result' => 'Result',
    ],
    'purposes' => [
        'connection_test' => 'Connection test',
        'explain_operation' => 'Explain this operation',
        'extract_contract' => 'Contract extraction',
        'extract_sof' => 'Statement of facts extraction',
        'executive_reading' => 'Executive reading',
        'claim_letter' => 'Claim letter draft',
    ],
    'statuses' => [
        'succeeded' => 'Answered',
        'failed' => 'Failed',
        'refused' => 'Not sent',
    ],
    'errors' => [
        'disabled' => 'AI is switched off for this installation.',
        'not_configured' => 'No AI provider is configured: add a model and an API key to the environment.',
        'transport' => 'The provider could not be reached: :detail',
        'empty' => 'The provider answered with nothing.',
        'budget' => 'This month\'s AI budget (:detail USD) is spent; no further calls are made.',
    ],
    'flash' => [
        'tested' => 'Answered by :model in :ms ms: :answer',
    ],
];
