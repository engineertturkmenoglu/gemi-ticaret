<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use RuntimeException;

/**
 * Builds small JPEGs carrying chosen EXIF tags (camera, software, times, GPS) for tests and demo
 * data. Writes a little-endian TIFF structure into an APP1 segment of a GD-rendered image.
 */
final class ExifJpeg
{
    private const int ASCII = 2;

    private const int SHORT = 3;

    private const int LONG = 4;

    private const int RATIONAL = 5;

    /**
     * @param  array{make?: string, model?: string, software?: string, modified?: string, original?: string, offset?: string, lat?: float, lng?: float}  $tags
     *                                                                                                                                                          Times as "Y:m:d H:i:s"; offset as "+03:00".
     */
    public static function make(array $tags = [], string $label = 'TICKET'): string
    {
        $image = imagecreatetruecolor(320, 200);
        if ($image === false) {
            throw new RuntimeException('GD could not create an image.');
        }
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 245, 245, 240));
        imagestring($image, 5, 20, 90, $label, (int) imagecolorallocate($image, 20, 20, 20));
        ob_start();
        imagejpeg($image, null, 80);
        $jpeg = (string) ob_get_clean();

        if ($tags === []) {
            return $jpeg;
        }

        $tiff = self::tiff($tags);
        $segment = "Exif\0\0".$tiff;

        return "\xFF\xD8\xFF\xE1".pack('n', strlen($segment) + 2).$segment.substr($jpeg, 2);
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private static function tiff(array $tags): string
    {
        $ifd0 = [];
        foreach (['make' => 0x010F, 'model' => 0x0110, 'software' => 0x0131, 'modified' => 0x0132] as $key => $tag) {
            if (isset($tags[$key])) {
                $ifd0[$tag] = [self::ASCII, (string) $tags[$key]];
            }
        }

        $exif = [];
        if (isset($tags['original'])) {
            $exif[0x9003] = [self::ASCII, (string) $tags['original']];
        }
        if (isset($tags['offset'])) {
            $exif[0x9011] = [self::ASCII, (string) $tags['offset']];
        }

        $gps = [];
        if (isset($tags['lat'], $tags['lng'])) {
            $gps[0x0000] = [self::SHORT + 100, "\x02\x03\x00\x00"]; // GPSVersionID as BYTE[4]
            $gps[0x0001] = [self::ASCII, $tags['lat'] < 0 ? 'S' : 'N'];
            $gps[0x0002] = [self::RATIONAL, self::dms(abs((float) $tags['lat']))];
            $gps[0x0003] = [self::ASCII, $tags['lng'] < 0 ? 'W' : 'E'];
            $gps[0x0004] = [self::RATIONAL, self::dms(abs((float) $tags['lng']))];
        }

        // Pointers are LONG placeholders first so the IFD sizes are known before offsets are.
        if ($exif !== []) {
            $ifd0[0x8769] = [self::LONG, 0];
        }
        if ($gps !== []) {
            $ifd0[0x8825] = [self::LONG, 0];
        }

        $start0 = 8;
        $startExif = $start0 + strlen(self::ifd($ifd0, $start0));
        $startGps = $startExif + ($exif !== [] ? strlen(self::ifd($exif, $startExif)) : 0);
        if ($exif !== []) {
            $ifd0[0x8769] = [self::LONG, $startExif];
        }
        if ($gps !== []) {
            $ifd0[0x8825] = [self::LONG, $startGps];
        }

        return "II\x2A\x00".pack('V', $start0)
            .self::ifd($ifd0, $start0)
            .($exif !== [] ? self::ifd($exif, $startExif) : '')
            .($gps !== [] ? self::ifd($gps, $startGps) : '');
    }

    /**
     * @return list<array{int, int}>
     */
    private static function dms(float $decimal): array
    {
        $degrees = (int) floor($decimal);
        $minutesFloat = ($decimal - $degrees) * 60;
        $minutes = (int) floor($minutesFloat);
        $seconds = (int) round(($minutesFloat - $minutes) * 60 * 10000);

        return [[$degrees, 1], [$minutes, 1], [$seconds, 10000]];
    }

    /**
     * @param  array<int, array{int, mixed}>  $entries
     */
    private static function ifd(array $entries, int $offset): string
    {
        ksort($entries);
        $dataOffset = $offset + 2 + 12 * count($entries) + 4;
        $head = pack('v', count($entries));
        $data = '';

        foreach ($entries as $tag => [$type, $value]) {
            [$typeCode, $count, $bytes] = match ($type) {
                self::ASCII => [self::ASCII, strlen((string) $value) + 1, $value."\0"],
                self::LONG => [self::LONG, 1, pack('V', $value)],
                self::SHORT + 100 => [1, 4, $value],
                self::RATIONAL => [self::RATIONAL, count($value), implode('', array_map(fn (array $r) => pack('VV', $r[0], $r[1]), $value))],
                default => throw new RuntimeException('Unsupported EXIF type.'),
            };

            if (strlen($bytes) <= 4) {
                $head .= pack('vvV', $tag, $typeCode, $count).str_pad($bytes, 4, "\0");
            } else {
                if (strlen($bytes) % 2 === 1) {
                    $bytes .= "\0";
                }
                $head .= pack('vvVV', $tag, $typeCode, $count, $dataOffset + strlen($data));
                $data .= $bytes;
            }
        }

        return $head.pack('V', 0).$data;
    }
}
