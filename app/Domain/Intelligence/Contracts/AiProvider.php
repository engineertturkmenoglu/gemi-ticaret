<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Contracts;

use App\Domain\Intelligence\DTOs\AiCompletion;
use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Exceptions\AiUnavailable;

interface AiProvider
{
    /**
     * @throws AiUnavailable when the provider cannot answer
     */
    public function complete(AiPrompt $prompt): AiCompletion;

    /** Short provider name for the log, e.g. "claude". */
    public function name(): string;

    /** The model this provider is configured to call. */
    public function model(): string;

    /** False when there is no key or the feature is switched off — callers must degrade, not fail. */
    public function isConfigured(): bool;
}
