<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\DTOs;

/**
 * What a provider gave back, with the metering the log needs. Token counts come from the provider;
 * when it reports none they stay at zero rather than being guessed.
 */
final readonly class AiCompletion
{
    public function __construct(
        public string $text,
        public string $model,
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public ?string $stopReason = null,
    ) {}
}
