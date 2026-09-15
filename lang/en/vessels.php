<?php

declare(strict_types=1);

return [
    'title' => 'Vessels',
    'subtitle' => 'Vessels your company charters, nominates or receives cargo from.',
    'new' => 'New vessel',
    'edit' => 'Edit vessel',
    'search' => 'Search name or IMO number',
    'all_types' => 'All types',
    'empty' => 'No vessels match your filters.',
    'fetch' => 'Fetch particulars',
    'fetch_help' => 'Fills empty fields from the connected vessel data provider. Values you entered are never overwritten.',
    'source' => 'Particulars from :source, :time',
    'fields' => [
        'name' => 'Name',
        'vessel_type' => 'Type',
        'imo_number' => 'IMO number',
        'flag_country_code' => 'Flag',
        'mmsi' => 'MMSI',
        'call_sign' => 'Call sign',
        'year_built' => 'Year built',
        'deadweight' => 'Deadweight',
        'deadweight_unit' => 'Unit',
        'gross_tonnage' => 'Gross tonnage',
        'notes' => 'Notes',
    ],
    'types' => [
        'bulk_carrier' => 'Bulk carrier',
        'general_cargo' => 'General cargo',
        'multipurpose' => 'Multipurpose',
        'tanker' => 'Tanker',
        'container' => 'Container ship',
        'roro' => 'Ro-Ro',
        'barge' => 'Barge',
        'other' => 'Other',
    ],
    'errors' => [
        'invalid_imo' => 'This is not a valid IMO number (7 digits with a valid check digit).',
        'imo_exists' => 'A vessel with this IMO number already exists in your company.',
    ],
    'flash' => [
        'saved' => 'Vessel saved.',
        'fetched' => ':count field filled from the provider.|:count fields filled from the provider.',
        'nothing_fetched' => 'The provider returned nothing new for this vessel.',
    ],
];
