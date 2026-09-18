<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Exceptions;

use RuntimeException;

/**
 * A third party could not be reached or answered with something unusable. Callers record it and carry on —
 * no feature of this product may stop working because an integration is down.
 */
final class IntegrationUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reasonKey, public readonly ?string $detail = null)
    {
        parent::__construct($detail ?? $reasonKey);
    }

    public static function notConfigured(string $provider): self
    {
        return new self('integrations.errors.not_configured', $provider);
    }

    public static function transport(string $detail): self
    {
        return new self('integrations.errors.transport', $detail);
    }

    public static function unreadable(string $detail): self
    {
        return new self('integrations.errors.unreadable', $detail);
    }
}
