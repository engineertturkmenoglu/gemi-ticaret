<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Services;

use Illuminate\Support\Str;

/**
 * One matching key per physical asset, whatever way a clerk, a weighbridge or a spreadsheet wrote
 * it: "31 abc 123", "31-ABC-123" and "31ABC123" are the same truck.
 */
final class IdentifierNormalizer
{
    public function normalize(string $identifier): string
    {
        return (string) preg_replace('/[^A-Z0-9]/', '', Str::upper(Str::ascii($identifier)));
    }
}
