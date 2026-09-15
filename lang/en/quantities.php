<?php

declare(strict_types=1);

return [
    'title' => 'Vessel quantities',
    'open' => 'Quantities',
    'subtitle' => ':commodity · :load → :discharge. Bill of lading, draft surveys and ship\'s figures that the reconciliation compares.',
    'none' => 'Not recorded yet.',
    'record' => 'Record a figure',
    'record_help' => 'Enter the figure as written on the report. Times are local time at the port of that figure.',
    'submit' => 'Record figure',
    'correct' => 'Correct',
    'moisture_value' => 'moisture :pct %',
    'dry' => 'dry :quantity',
    'as_captured' => 'entered as :value :unit',
    'by_surveyor' => 'surveyor :name',
    'reference_value' => 'ref. :reference',
    'kinds' => [
        'bill_of_lading' => 'Bill of lading',
        'load_draft_survey' => 'Load port draft survey',
        'discharge_draft_survey' => 'Discharge port draft survey',
        'ship_figure_load' => 'Ship\'s figure at loading',
        'ship_figure_discharge' => 'Ship\'s figure at discharge',
    ],
    'fields' => [
        'kind' => 'Figure',
        'quantity' => 'Quantity',
        'unit' => 'Unit',
        'measured_at' => 'Date of figure',
        'confidence' => 'Confidence',
        'moisture_pct' => 'Moisture (%)',
        'surveyor' => 'Surveyor',
        'source_document' => 'Source document',
        'reference' => 'Report / BL number',
        'notes' => 'Notes',
    ],
    'hints' => [
        'measured_at' => 'Local time at the port where the figure was established.',
        'moisture' => 'Wet basis. Used to compare dry quantities.',
    ],
    'errors' => [
        'positive' => 'The quantity must be greater than zero.',
        'confidence' => 'Choose confirmed, surveyor, estimated or disputed.',
        'moisture_not_governed' => 'This commodity is not moisture-governed; leave moisture empty or change the commodity.',
        'moisture_range' => 'Moisture must be at least 0 % and below 100 %.',
        'not_a_surveyor' => 'The selected counterparty is not a surveyor.',
        'document_not_in_operation' => 'The source document must be attached to this operation.',
    ],
    'flash' => [
        'recorded' => 'Figure recorded.',
        'corrected' => 'Figure corrected; the previous figure is kept.',
    ],
];
