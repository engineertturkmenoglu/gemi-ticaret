<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Providers;

use App\Domain\Intelligence\Contracts\AiProvider;
use App\Domain\Intelligence\DTOs\AiCompletion;
use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Exceptions\AiUnavailable;

/**
 * The default: no provider. Every AI feature has to work around this, which is how we keep the
 * promise that the product is fully functional with AI switched off.
 */
final class NullAiProvider implements AiProvider
{
    public function complete(AiPrompt $prompt): AiCompletion
    {
        throw AiUnavailable::notConfigured();
    }

    public function name(): string
    {
        return 'none';
    }

    public function model(): string
    {
        return '—';
    }

    public function isConfigured(): bool
    {
        return false;
    }
}
