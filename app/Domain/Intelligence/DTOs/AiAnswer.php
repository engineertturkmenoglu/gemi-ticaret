<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\DTOs;

use App\Models\AiInteraction;

final readonly class AiAnswer
{
    public function __construct(
        public string $text,
        public AiInteraction $interaction,
    ) {}
}
