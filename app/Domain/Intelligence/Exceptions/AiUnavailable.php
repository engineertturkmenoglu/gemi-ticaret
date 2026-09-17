<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Exceptions;

use RuntimeException;

/**
 * The provider could not answer: switched off, no key, a transport error or a refusal. Callers show
 * the reason and carry on — no feature of this product depends on AI being reachable.
 */
final class AiUnavailable extends RuntimeException
{
    public function __construct(public readonly string $reasonKey, public readonly ?string $detail = null)
    {
        parent::__construct($detail ?? $reasonKey);
    }

    public static function disabled(): self
    {
        return new self('ai.errors.disabled');
    }

    public static function notConfigured(): self
    {
        return new self('ai.errors.not_configured');
    }

    public static function transport(string $detail): self
    {
        return new self('ai.errors.transport', $detail);
    }

    public static function empty(): self
    {
        return new self('ai.errors.empty');
    }
}
