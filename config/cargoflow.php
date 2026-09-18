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
        // Published exchange rates: 'none' (rates entered by hand) or 'tcmb' (the Turkish central bank bulletin).
        'exchange_rates' => env('EXCHANGE_RATE_FEED', 'none'),
        'tcmb_base_url' => env('TCMB_BASE_URL', 'https://www.tcmb.gov.tr'),
        // A CSV export to screen names and identifiers against (OFAC SDN, the EU consolidated list, an own list).
        'sanctions_list' => env('SANCTIONS_LIST_PATH', ''),
        // Vessel positions (AIS): any vendor answering a URL with JSON. {imo} and {mmsi} are substituted.
        'position_url' => env('AIS_POSITION_URL', ''),
        'position_headers' => ['Authorization' => env('AIS_AUTH_HEADER', '')],
        'position_fields' => [
            'latitude' => env('AIS_FIELD_LATITUDE', 'latitude'),
            'longitude' => env('AIS_FIELD_LONGITUDE', 'longitude'),
            'reported_at' => env('AIS_FIELD_REPORTED_AT', 'timestamp'),
            'speed_knots' => env('AIS_FIELD_SPEED', 'speed'),
            'course_degrees' => env('AIS_FIELD_COURSE', 'course'),
            'destination' => env('AIS_FIELD_DESTINATION', 'destination'),
            'eta' => env('AIS_FIELD_ETA', 'eta'),
            'navigational_status' => env('AIS_FIELD_STATUS', 'status'),
        ],
        // A sighting older than this is shown as stale rather than as current.
        'position_stale_minutes' => (int) env('AIS_STALE_MINUTES', 360),
        // Inbound documents by e-mail: the domain addresses are formed on, and the secret the mail provider
        // must present. With no secret set the webhook refuses everything, which is the safe default.
        'inbound_domain' => env('INBOUND_MAIL_DOMAIN', ''),
        'inbound_secret' => env('INBOUND_MAIL_SECRET', ''),
        'inbound_max_attachment_bytes' => (int) env('INBOUND_MAX_ATTACHMENT_BYTES', 26214400),
        // ERP export: the secret batches are signed with, and where to post them (empty = download only).
        'erp_secret' => env('ERP_EXPORT_SECRET', ''),
        'erp_endpoint' => env('ERP_EXPORT_ENDPOINT', ''),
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

    /*
     * AI (Phase 7). Disabled by default: every feature must work without it. Keys come from the
     * environment, never from code. Prices are USD per million tokens and only meter usage.
     */
    'ai' => [
        'enabled' => (bool) env('AI_ENABLED', false),
        'provider' => env('AI_PROVIDER', 'claude'),
        'model' => env('AI_MODEL', 'claude-sonnet-5'),
        'api_key' => env('ANTHROPIC_API_KEY'),
        'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
        'api_version' => env('ANTHROPIC_API_VERSION', '2023-06-01'),
        'timeout' => (int) env('AI_TIMEOUT_SECONDS', 60),
        'attempts' => (int) env('AI_ATTEMPTS', 2),
        'queue' => env('AI_QUEUE', 'ai'),
        'monthly_budget_usd' => env('AI_MONTHLY_BUDGET_USD', '50'),
        'prices' => [
            'input_per_mtok' => env('AI_PRICE_INPUT_PER_MTOK', '3'),
            'output_per_mtok' => env('AI_PRICE_OUTPUT_PER_MTOK', '15'),
        ],
    ],

    'company_defaults' => [
        'timezone' => 'UTC',
        'reporting_currency' => 'USD',
        'mass_unit' => 't',
        'volume_unit' => 'm3',
    ],
];
