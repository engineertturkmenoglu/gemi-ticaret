<?php

declare(strict_types=1);

namespace App\Domain\Logistics\ValueObjects;

/**
 * ISO 6346 container number: 3-letter owner code, category (U/J/Z), 6-digit serial, check digit.
 */
final class ContainerNumber
{
    public static function isValid(string $input): bool
    {
        $code = strtoupper((string) preg_replace('/[\s\-]/', '', $input));

        if (preg_match('/^[A-Z]{3}[UJZ]\d{7}$/', $code) !== 1) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $sum += self::charValue($code[$i]) * (2 ** $i);
        }

        return ($sum % 11) % 10 === (int) $code[10];
    }

    /**
     * Letters map to 10..38 skipping multiples of 11 (A=10, B=12, … K=21, L=23 …).
     */
    private static function charValue(string $char): int
    {
        if (ctype_digit($char)) {
            return (int) $char;
        }

        $value = 10;
        for ($c = ord('A'); $c < ord($char); $c++) {
            $value++;
            if ($value % 11 === 0) {
                $value++;
            }
        }

        return $value;
    }
}
