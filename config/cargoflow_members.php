<?php

declare(strict_types=1);

return [
    // Invitation links expire after this many hours.
    'invitation_ttl_hours' => (int) env('INVITATION_TTL_HOURS', 168),
];
