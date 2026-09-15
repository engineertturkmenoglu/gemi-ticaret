<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;
use Throwable;

/**
 * Turns spreadsheet cells into exact decimals and UTC times using the options chosen for the file.
 */
final class CellParser
{
    public const array DATE_FORMATS = [
        'd.m.Y H:i' => '31.12.2026 18:30',
        'd/m/Y H:i' => '31/12/2026 18:30',
        'Y-m-d H:i' => '2026-12-31 18:30',
        'm/d/Y H:i' => '12/31/2026 18:30',
    ];

    /**
     * @return string|null|false null when empty, false when not a number
     */
    public function decimal(string|DateTimeInterface $cell, string $decimalSeparator): string|null|false
    {
        if ($cell instanceof DateTimeInterface) {
            return false;
        }
        $text = str_replace([' ', "\u{00A0}", "'"], '', $cell);
        if ($text === '') {
            return null;
        }

        // Thousands separators are the other symbol; they are removed only in well-formed groups.
        $thousands = $decimalSeparator === ',' ? '.' : ',';
        if (preg_match('/^-?\d{1,3}(\\'.$thousands.'\d{3})+(\\'.$decimalSeparator.'\d+)?$/', $text) === 1) {
            $text = str_replace($thousands, '', $text);
        }
        $text = str_replace($decimalSeparator, '.', $text);

        if (preg_match('/^-?\d+(\.\d+)?$/', $text) !== 1) {
            return false;
        }

        try {
            return (string) BigDecimal::of($text);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Wall-clock time in the given zone (the port's), returned in UTC.
     *
     * @return CarbonImmutable|null|false null when empty, false when unparseable
     */
    public function dateTime(string|DateTimeInterface $cell, string $format, DateTimeZone $zone): CarbonImmutable|null|false
    {
        if ($cell instanceof DateTimeInterface) {
            $parsed = \DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $cell->format('Y-m-d H:i:s'), $zone);

            return $parsed === false ? false : CarbonImmutable::instance($parsed)->utc();
        }
        if ($cell === '') {
            return null;
        }

        foreach ([str_replace('H:i', 'H:i:s', $format), $format] as $candidate) {
            $parsed = \DateTimeImmutable::createFromFormat('!'.$candidate, $cell, $zone);
            $errors = \DateTimeImmutable::getLastErrors();
            if ($parsed !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return CarbonImmutable::instance($parsed)->utc();
            }
        }

        return false;
    }
}
