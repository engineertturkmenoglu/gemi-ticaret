<?php

declare(strict_types=1);
use App\Domain\Vessel\Providers\NullVesselDataProvider;

return [
    /*
     * Enabled UI locales. Adding a language = add an entry here + lang/{code}/ files
     * (TranslationParityTest enforces completeness). `dir` prepares RTL locales such as Arabic.
     */
    'locales' => [
        'en' => ['name' => 'English', 'native' => 'English', 'dir' => 'ltr'],
        'tr' => ['name' => 'Turkish', 'native' => 'Türkçe', 'dir' => 'ltr'],
    ],

    /*
     * Defaults for newly registered companies. Every value is changeable in company settings;
     * nothing in the domain assumes these.
     */
    /*
     * External integrations (Phase 8). Each defaults to a null implementation so the product works
     * without credentials.
     */
    'integrations' => [
        'vessel_data' => env('VESSEL_DATA_PROVIDER', NullVesselDataProvider::class),
    ],

    /*
     * Ticket photo checks (Slice 3.4). Indicators for review, not automatic rejections.
     */
    'evidence' => [
        'photo_max_distance_m' => (int) env('EVIDENCE_PHOTO_MAX_DISTANCE_M', 1500),
        'photo_max_time_delta_minutes' => (int) env('EVIDENCE_PHOTO_MAX_TIME_DELTA_MINUTES', 45),
        'photo_max_modified_delay_seconds' => 120,
        // Case-insensitive fragments of the EXIF Software tag written by image editors.
        'editing_software' => [
            'photoshop', 'lightroom', 'gimp', 'snapseed', 'picsart', 'pixelmator', 'affinity', 'canva',
            'paint.net', 'facetune', 'photodirector', 'fotor', 'polarr', 'vsco', 'remini', 'luminar',
        ],
    ],

    /*
     * Anomaly detection (Slice 4.4). Trip transit norms come from the operation's own delivered trips;
     * this default applies until enough trips are delivered.
     */
    'anomalies' => [
        'default_transit_hours' => (int) env('ANOMALY_DEFAULT_TRANSIT_HOURS', 24),
    ],

    /*
     * Finance (Phase 6). A conversion may use a stored rate up to this many days older than the value date.
     */
    'finance' => [
        'rate_fallback_days' => (int) env('FX_RATE_FALLBACK_DAYS', 7),
        // A received invoice may differ from the expected figure by this much before it counts as overbilling.
        'invoice_tolerance_pct' => env('INVOICE_TOLERANCE_PCT', '1'),
    ],

    'company_defaults' => [
        'timezone' => 'UTC',
        'reporting_currency' => 'USD',
        'mass_unit' => 't',
        'volume_unit' => 'm3',
    ],
];
