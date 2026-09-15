<?php

declare(strict_types=1);

return [
    'photo' => 'Ticket photo',
    'attach' => 'Attach ticket photo',
    'attach_help' => 'The photo is checked against where and when the weighing was recorded.',
    'document_title' => 'Ticket photo · :vehicle #:sequence',
    'captured' => 'Taken :time',
    'distance' => ':distance m from :reference',
    'port_distance' => ':distance m from the port',
    'time_delta' => ':minutes min from the recorded weighing time',
    'camera' => 'Camera: :camera',
    'software' => 'Software: :software',
    'view_photo' => 'View photo',
    'references' => [
        'device' => 'the capture device position',
        'port' => 'the port',
    ],
    'statuses' => [
        'consistent' => 'Photo consistent',
        'partial' => 'Photo partly checked',
        'review' => 'Photo needs review',
    ],
    'flags' => [
        'far_from_site' => 'Taken far from the weighing location',
        'destination_at_port' => 'Destination ticket photographed at the port',
        'time_mismatch' => 'Taken at a different time than the recorded weighing',
        'captured_in_future' => 'Capture time is later than the upload',
        'editing_software' => 'Saved by image editing software',
        'modified_after_capture' => 'Image modified after it was taken',
        'photo_reused' => 'The same photo is attached to another weighing',
        'no_metadata' => 'No camera data (EXIF) in the image',
        'no_capture_time' => 'No capture time in the image',
        'no_location' => 'No GPS position in the image',
        'no_reference_location' => 'No known location to compare with',
        'timezone_assumed' => 'Camera time zone not recorded; port time assumed',
    ],
    'errors' => [
        'not_a_ticket' => 'Photos can only be attached to weighbridge measurements of a trip.',
        'not_an_image' => 'Please upload a photo (JPEG, PNG, WebP or HEIC).',
        'already_attached' => 'This photo is already attached to this measurement.',
    ],
    'flash' => [
        'attached' => 'Photo attached: :status.',
    ],
];
