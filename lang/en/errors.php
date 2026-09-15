<?php

declare(strict_types=1);

return [
    'home' => 'Go to dashboard',
    '403' => ['title' => 'Access denied', 'body' => 'Your role in this company does not include permission for this page. Ask a company administrator if you need access.'],
    '404' => ['title' => 'Not found', 'body' => 'This page or record does not exist in your current company.'],
    '419' => ['title' => 'Session expired', 'body' => 'Your session expired for security reasons. Go back, refresh the page and try again.'],
    '429' => ['title' => 'Too many requests', 'body' => 'Please wait a moment before trying again.'],
    '500' => ['title' => 'Something went wrong', 'body' => 'An unexpected error occurred. It has been logged; please try again shortly.'],
];
