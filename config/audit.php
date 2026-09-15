<?php

declare(strict_types=1);

$decode = static fn (mixed $key): ?string => ! is_string($key) || $key === '' ? null : (base64_decode($key, true) ?: null);

return [
    /*
     * HMAC key of the tamper-evident audit chain (ADR-010). Rows record the key id they were
     * signed with; keep retired keys in `keys` so historic chains stay verifiable after rotation.
     */
    'key_id' => env('AUDIT_KEY_ID', 'k1'),

    'keys' => array_filter([
        env('AUDIT_KEY_ID', 'k1') => $decode(env('AUDIT_HMAC_KEY')),
    ]),

    /*
     * Attributes never written to the audit log, on any model.
     */
    'redacted_attributes' => [
        'password',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ],
];
