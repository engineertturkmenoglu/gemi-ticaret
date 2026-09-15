<?php

declare(strict_types=1);

namespace App\Domain\Evidence\ValueObjects;

use App\Domain\Evidence\Enums\PhotoFlag;
use App\Domain\Evidence\Enums\PhotoVerificationStatus;

final readonly class PhotoVerification
{
    /**
     * @param  list<PhotoFlag>  $flags
     */
    public function __construct(
        public PhotoVerificationStatus $status,
        public array $flags,
        public ?int $distanceM,
        public ?int $portDistanceM,
        public ?int $timeDeltaSeconds,
    ) {}
}
