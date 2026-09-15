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

    'company_defaults' => [
        'timezone' => 'UTC',
        'reporting_currency' => 'USD',
        'mass_unit' => 't',
        'volume_unit' => 'm3',
    ],
];
