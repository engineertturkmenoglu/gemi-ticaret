<?php

declare(strict_types=1);

namespace App\Support\Numbers;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use NumberFormatter;

/**
 * Locale-aware presentation of arbitrary-precision decimals without ever converting them to a PHP
 * float (NumberFormatter only accepts floats under strict types). Separators and the currency
 * pattern come from ICU; digits come from the decimal string. Grouping is by thousands.
 */
final class LocaleDecimalFormatter
{
    /**
     * @param  non-negative-int  $scale
     */
    public static function number(BigDecimal $value, int $scale, string $locale): string
    {
        $formatter = new NumberFormatter($locale, NumberFormatter::DECIMAL);

        return self::digits(
            $value,
            $scale,
            $formatter->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL),
            $formatter->getSymbol(NumberFormatter::GROUPING_SEPARATOR_SYMBOL),
            $formatter->getSymbol(NumberFormatter::MINUS_SIGN_SYMBOL),
        );
    }

    /**
     * @param  non-negative-int  $scale
     */
    public static function currency(BigDecimal $value, int $scale, string $currency, string $locale): string
    {
        $formatter = new NumberFormatter($locale, NumberFormatter::CURRENCY);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $scale);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $scale);

        $decimal = $formatter->getSymbol(NumberFormatter::MONETARY_SEPARATOR_SYMBOL);
        $group = $formatter->getSymbol(NumberFormatter::MONETARY_GROUPING_SEPARATOR_SYMBOL);
        $rounded = $value->toScale($scale, RoundingMode::HalfUp);

        // A pattern rendered for ±1 carries the currency symbol position, spacing and sign.
        $template = (string) $formatter->formatCurrency($rounded->isNegative() ? -1.0 : 1.0, $currency);
        $placeholder = self::digits(BigDecimal::one(), $scale, $decimal, $group, '');
        $actual = self::digits($rounded->abs(), $scale, $decimal, $group, '');

        $position = mb_strpos($template, $placeholder);

        return $position === false
            ? $actual.' '.$currency
            : mb_substr($template, 0, $position).$actual.mb_substr($template, $position + mb_strlen($placeholder));
    }

    /**
     * @param  non-negative-int  $scale
     */
    private static function digits(BigDecimal $value, int $scale, string $decimal, string $group, string $minus): string
    {
        $rounded = $value->toScale($scale, RoundingMode::HalfUp);
        [$integer, $fraction] = array_pad(explode('.', $rounded->abs()->toString(), 2), 2, '');

        $groups = [];
        for ($end = strlen($integer); $end > 0; $end -= 3) {
            array_unshift($groups, substr($integer, max(0, $end - 3), $end - max(0, $end - 3)));
        }

        return ($rounded->isNegative() ? $minus : '')
            .implode($group, $groups)
            .($scale > 0 ? $decimal.$fraction : '');
    }
}
