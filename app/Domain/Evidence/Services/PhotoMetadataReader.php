<?php

declare(strict_types=1);

namespace App\Domain\Evidence\Services;

use App\Domain\Evidence\ValueObjects\PhotoMetadata;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Throwable;

/**
 * Extracts capture time, GPS position and camera/software tags from JPEG/TIFF EXIF. Formats PHP
 * cannot read (HEIC, WebP, PNG) yield "no metadata" rather than guesses.
 */
final class PhotoMetadataReader
{
    private const array READABLE = ['image/jpeg', 'image/tiff'];

    public function read(string $path, string $mime, DateTimeZone $fallbackZone): PhotoMetadata
    {
        if (! in_array($mime, self::READABLE, true)) {
            return PhotoMetadata::none();
        }

        try {
            $exif = @exif_read_data($path, null, true);
        } catch (Throwable) {
            $exif = false;
        }
        if (! is_array($exif) || (! isset($exif['IFD0']) && ! isset($exif['EXIF']) && ! isset($exif['GPS']))) {
            return PhotoMetadata::none();
        }

        $ifd0 = is_array($exif['IFD0'] ?? null) ? $exif['IFD0'] : [];
        $sub = is_array($exif['EXIF'] ?? null) ? $exif['EXIF'] : [];
        $gps = is_array($exif['GPS'] ?? null) ? $exif['GPS'] : [];

        $offset = $this->text($sub['OffsetTimeOriginal'] ?? $sub['UndefinedTag:0x9011'] ?? null);
        $zone = $this->zone($offset);
        $original = $this->time($sub['DateTimeOriginal'] ?? null, $zone ?? $fallbackZone);
        $modifiedOffset = $this->zone($this->text($sub['OffsetTime'] ?? $sub['UndefinedTag:0x9010'] ?? null));
        $modified = $this->time($ifd0['DateTime'] ?? null, $modifiedOffset ?? $zone ?? $fallbackZone);

        return new PhotoMetadata(
            hasMetadata: true,
            capturedAt: $original,
            offsetKnown: $original !== null && $zone !== null,
            modifiedAt: $modified,
            latitude: $this->coordinate($gps['GPSLatitude'] ?? null, $gps['GPSLatitudeRef'] ?? null, 90),
            longitude: $this->coordinate($gps['GPSLongitude'] ?? null, $gps['GPSLongitudeRef'] ?? null, 180),
            make: $this->text($ifd0['Make'] ?? null, 100),
            model: $this->text($ifd0['Model'] ?? null, 100),
            software: $this->text($ifd0['Software'] ?? null, 150),
        );
    }

    private function text(mixed $value, int $max = 60): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $clean = trim((string) preg_replace('/[^\P{C}]+/u', '', $value));

        return $clean === '' ? null : mb_substr($clean, 0, $max);
    }

    private function zone(?string $offset): ?DateTimeZone
    {
        if ($offset === null || preg_match('/^[+-](0\d|1[0-4]):[0-5]\d$/', $offset) !== 1) {
            return null;
        }

        return new DateTimeZone($offset);
    }

    private function time(mixed $value, DateTimeZone $zone): ?CarbonImmutable
    {
        $text = $this->text($value);
        if ($text === null || preg_match('/^\d{4}:\d{2}:\d{2} \d{2}:\d{2}:\d{2}$/', $text) !== 1 || str_starts_with($text, '0000')) {
            return null;
        }
        $parsed = CarbonImmutable::createFromFormat('Y:m:d H:i:s', $text, $zone);

        return $parsed === null ? null : $parsed->utc();
    }

    /**
     * Degrees/minutes/seconds rationals to signed decimal degrees (scale 6), computed exactly.
     */
    private function coordinate(mixed $parts, mixed $ref, int $limit): ?string
    {
        if (! is_array($parts) || count($parts) !== 3 || ! is_string($ref)) {
            return null;
        }

        try {
            $values = array_map(function (mixed $part): BigRational {
                if (! is_string($part) || preg_match('/^\d+\/[1-9]\d*$/', $part) !== 1) {
                    throw new \InvalidArgumentException('Invalid rational');
                }

                return BigRational::of($part);
            }, array_values($parts));
        } catch (Throwable) {
            return null;
        }

        $degrees = $values[0]->plus($values[1]->dividedBy(60))->plus($values[2]->dividedBy(3600));
        $decimal = $degrees->toScale(6, RoundingMode::HalfUp);
        if ($decimal->isGreaterThan($limit)) {
            return null;
        }
        if (in_array(strtoupper(trim($ref)), ['S', 'W'], true)) {
            $decimal = $decimal->negated();
        }

        return (string) BigDecimal::of($decimal);
    }
}
