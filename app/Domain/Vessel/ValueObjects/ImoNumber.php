<?php

declare(strict_types=1);

namespace App\Domain\Vessel\ValueObjects;

use InvalidArgumentException;
use Stringable;

/**
 * IMO ship identification number: 7 digits, the last being a check digit
 * (sum of the first six digits weighted 7..2, modulo 10).
 */
final readonly class ImoNumber implements Stringable
{
    private function __construct(public string $value) {}

    public static function fromString(string $input): self
    {
        $digits = preg_replace('/^IMO\s*/i', '', trim($input)) ?? '';

        if (! self::isValid($digits)) {
            throw new InvalidArgumentException("Invalid IMO number [{$input}].");
        }

        return new self($digits);
    }

    public static function isValid(string $input): bool
    {
        $digits = preg_replace('/^IMO\s*/i', '', trim($input)) ?? '';

        if (preg_match('/^\d{7}$/', $digits) !== 1) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 6; $i++) {
            $sum += (int) $digits[$i] * (7 - $i);
        }

        return $sum % 10 === (int) $digits[6];
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
