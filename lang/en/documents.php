<?php

declare(strict_types=1);

return [
    'title' => 'Documents',
    'empty' => 'No documents attached yet.',
    'upload' => 'Upload document',
    'upload_help' => 'PDF, images, Word, Excel, CSV or text up to 25 MB. Files are stored privately and fingerprinted (SHA-256).',
    'download' => 'Download',
    'delete' => 'Remove',
    'delete_confirm' => 'Remove this document from the list? The original file is kept for the audit trail.',
    'uploaded_by' => ':name, :time',
    'fingerprint' => 'SHA-256 :hash',
    'fields' => [
        'file' => 'File',
        'document_type' => 'Document type',
        'title' => 'Title',
    ],
    'types' => [
        'bill_of_lading' => 'Bill of lading',
        'sales_contract' => 'Sales contract',
        'purchase_contract' => 'Purchase contract',
        'charter_party' => 'Charter party',
        'notice_of_readiness' => 'Notice of readiness',
        'statement_of_facts' => 'Statement of facts',
        'draft_survey_report' => 'Draft survey report',
        'weighbridge_ticket' => 'Weighbridge ticket',
        'certificate_of_quality' => 'Certificate of quality',
        'invoice' => 'Invoice',
        'correspondence' => 'Correspondence',
        'import_file' => 'Import file',
        'other' => 'Other',
    ],
    'errors' => [
        'type_not_allowed' => 'This file type is not accepted.',
        'size' => 'The file is empty or larger than 25 MB.',
        'duplicate' => 'This exact file is already attached here.',
        'storage' => 'The file could not be stored. Please try again.',
        'in_use_as_evidence' => 'This document is evidence for recorded data and cannot be removed.',
        'integrity' => 'This document failed its integrity check and cannot be served. The incident has been recorded.',
    ],
    'flash' => [
        'uploaded' => 'Document uploaded.',
        'deleted' => 'Document removed.',
    ],
];
