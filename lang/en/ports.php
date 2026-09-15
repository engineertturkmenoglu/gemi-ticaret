<?php

declare(strict_types=1);

return [
    'title' => 'Ports',
    'subtitle' => 'Reference ports shared by all companies plus the ports, terminals and jetties your company defines. Operational events are always shown in the port\'s own time zone.',
    'new' => 'New port',
    'edit' => 'Edit port',
    'search' => 'Search name or UN/LOCODE',
    'all_countries' => 'All countries',
    'all_scopes' => 'All ports',
    'scope_global' => 'Reference ports',
    'scope_company' => 'Our ports',
    'reference' => 'Reference',
    'company_defined' => 'Company-defined',
    'reference_notice' => 'Reference ports are maintained by CargoFlow and cannot be edited. Define your own port if you need different details.',
    'local_time' => 'Local time now',
    'empty' => 'No ports match your filters.',
    'fields' => [
        'name' => 'Name',
        'unlocode' => 'UN/LOCODE',
        'country_code' => 'Country',
        'timezone' => 'Time zone',
        'latitude' => 'Latitude',
        'longitude' => 'Longitude',
    ],
    'hints' => [
        'unlocode' => 'Five characters, e.g. TRISK. Leave empty for private terminals or jetties.',
        'timezone' => 'Required: statements of facts and laytime use the port\'s local time.',
    ],
    'errors' => [
        'unlocode_exists' => 'A port with this UN/LOCODE already exists.',
    ],
    'flash' => [
        'saved' => 'Port saved.',
    ],
];
