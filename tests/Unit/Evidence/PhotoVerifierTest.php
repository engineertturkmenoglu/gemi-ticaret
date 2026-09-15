<?php

declare(strict_types=1);

namespace Tests\Unit\Evidence;

use App\Domain\Evidence\Enums\PhotoFlag;
use App\Domain\Evidence\Enums\PhotoVerificationStatus;
use App\Domain\Evidence\Services\GeoDistance;
use App\Domain\Evidence\Services\PhotoMetadataReader;
use App\Domain\Evidence\Services\PhotoVerifier;
use App\Domain\Evidence\ValueObjects\GeoPoint;
use App\Domain\Evidence\ValueObjects\PhotoMetadata;
use App\Domain\Evidence\ValueObjects\PhotoVerification;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\ExifJpeg;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PhotoVerifierTest extends TestCase
{
    private const string PORT_LAT = '36.587000';

    private const string PORT_LNG = '36.173000';

    private function file(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'exif').'.jpg';
        file_put_contents($path, $bytes);

        return $path;
    }

    private function verify(PhotoMetadata $photo, bool $destination = false, bool $reused = false, ?GeoPoint $reference = null): PhotoVerification
    {
        $port = new GeoPoint(self::PORT_LAT, self::PORT_LNG);

        return (new PhotoVerifier(new GeoDistance))->verify(
            $photo,
            CarbonImmutable::parse('2026-09-15 07:05:00', 'UTC'),
            CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'),
            $destination ? $reference : ($reference ?? $port),
            $port,
            $destination,
            $reused,
        );
    }

    #[Test]
    public function the_reader_extracts_time_with_offset_gps_and_camera_tags(): void
    {
        $path = $this->file(ExifJpeg::make([
            'make' => 'Samsung', 'model' => 'SM-A546B', 'software' => 'A546BXXU5CXB1',
            'original' => '2026:09:15 10:05:12', 'modified' => '2026:09:15 10:05:12', 'offset' => '+03:00',
            'lat' => 36.5871, 'lng' => -36.1734,
        ]));

        $meta = (new PhotoMetadataReader)->read($path, 'image/jpeg', new DateTimeZone('UTC'));

        $this->assertTrue($meta->hasMetadata);
        $this->assertSame('2026-09-15 07:05:12', $meta->capturedAt?->format('Y-m-d H:i:s'));
        $this->assertTrue($meta->offsetKnown);
        $this->assertSame('36.587100', $meta->latitude);
        $this->assertSame('-36.173400', $meta->longitude);
        $this->assertSame('Samsung', $meta->make);
        $this->assertSame('A546BXXU5CXB1', $meta->software);
    }

    #[Test]
    public function without_an_offset_the_fallback_zone_is_assumed(): void
    {
        $path = $this->file(ExifJpeg::make(['original' => '2026:09:15 10:05:00']));

        $meta = (new PhotoMetadataReader)->read($path, 'image/jpeg', new DateTimeZone('Europe/Istanbul'));

        $this->assertSame('2026-09-15 07:05:00', $meta->capturedAt?->format('Y-m-d H:i:s'));
        $this->assertFalse($meta->offsetKnown);
        $this->assertNull($meta->latitude);
    }

    #[Test]
    public function images_without_exif_or_unreadable_formats_have_no_metadata(): void
    {
        $this->assertFalse((new PhotoMetadataReader)->read($this->file(ExifJpeg::make()), 'image/jpeg', new DateTimeZone('UTC'))->hasMetadata);
        $this->assertFalse((new PhotoMetadataReader)->read($this->file('not really'), 'image/heic', new DateTimeZone('UTC'))->hasMetadata);
    }

    #[Test]
    public function distance_is_the_great_circle_distance_in_metres(): void
    {
        $geo = new GeoDistance;
        $this->assertSame(0, $geo->meters('36.587', '36.173', '36.587', '36.173'));
        // One thousandth of a degree of latitude ≈ 111 m.
        $this->assertSame(111, $geo->meters('36.587', '36.173', '36.588', '36.173'));
        // Iskenderun port → Mersin port, roughly 139 km.
        $this->assertEqualsWithDelta(139_000, $geo->meters('36.587', '36.173', '36.795', '34.640'), 2_000);
    }

    #[Test]
    public function a_photo_taken_at_the_place_and_time_of_weighing_is_consistent(): void
    {
        $result = $this->verify(new PhotoMetadata(true, CarbonImmutable::parse('2026-09-15 07:10:00', 'UTC'), true, null, '36.588000', '36.174000'));

        $this->assertSame(PhotoVerificationStatus::Consistent, $result->status);
        $this->assertSame([], $result->flags);
        $this->assertSame(300, $result->timeDeltaSeconds);
        $this->assertLessThan(200, $result->distanceM);
    }

    #[Test]
    public function place_time_software_modification_and_reuse_inconsistencies_need_review(): void
    {
        $far = $this->verify(new PhotoMetadata(true, CarbonImmutable::parse('2026-09-15 07:05:00', 'UTC'), true, null, '36.795000', '34.640000'));
        $this->assertSame(PhotoVerificationStatus::Review, $far->status);
        $this->assertSame([PhotoFlag::FarFromSite], $far->flags);

        $late = $this->verify(new PhotoMetadata(true, CarbonImmutable::parse('2026-09-15 08:00:01', 'UTC'), true, null, self::PORT_LAT, self::PORT_LNG));
        $this->assertSame([PhotoFlag::TimeMismatch], $late->flags);
        $onTheLimit = $this->verify(new PhotoMetadata(true, CarbonImmutable::parse('2026-09-15 07:50:00', 'UTC'), true, null, self::PORT_LAT, self::PORT_LNG));
        $this->assertSame([], $onTheLimit->flags);

        $edited = $this->verify(new PhotoMetadata(true, CarbonImmutable::parse('2026-09-15 07:05:00', 'UTC'), true, CarbonImmutable::parse('2026-09-15 09:00:00', 'UTC'), self::PORT_LAT, self::PORT_LNG, software: 'Adobe Photoshop 25.0 (Windows)'));
        $this->assertSame([PhotoFlag::ModifiedAfterCapture, PhotoFlag::EditingSoftware], $edited->flags);

        $future = $this->verify(new PhotoMetadata(true, CarbonImmutable::parse('2026-09-15 13:00:00', 'UTC'), true, null, self::PORT_LAT, self::PORT_LNG));
        $this->assertContains(PhotoFlag::CapturedInFuture, $future->flags);

        $reused = $this->verify(new PhotoMetadata(true, CarbonImmutable::parse('2026-09-15 07:05:00', 'UTC'), true, null, self::PORT_LAT, self::PORT_LNG), reused: true);
        $this->assertSame(PhotoVerificationStatus::Review, $reused->status);
        $this->assertSame([PhotoFlag::PhotoReused], $reused->flags);
    }

    #[Test]
    public function a_destination_ticket_photographed_at_the_port_is_flagged(): void
    {
        $result = $this->verify(new PhotoMetadata(true, CarbonImmutable::parse('2026-09-15 07:05:00', 'UTC'), true, null, self::PORT_LAT, self::PORT_LNG), destination: true);

        $this->assertSame(PhotoVerificationStatus::Review, $result->status);
        $this->assertSame([PhotoFlag::NoReferenceLocation, PhotoFlag::DestinationAtPort], $result->flags);
        $this->assertSame(0, $result->portDistanceM);
        $this->assertNull($result->distanceM);
    }

    #[Test]
    public function missing_data_is_a_limitation_not_an_accusation(): void
    {
        $none = $this->verify(PhotoMetadata::none());
        $this->assertSame(PhotoVerificationStatus::Partial, $none->status);
        $this->assertSame([PhotoFlag::NoMetadata], $none->flags);

        $noGps = $this->verify(new PhotoMetadata(true, CarbonImmutable::parse('2026-09-15 07:05:00', 'UTC'), false));
        $this->assertSame(PhotoVerificationStatus::Partial, $noGps->status);
        $this->assertSame([PhotoFlag::NoLocation, PhotoFlag::TimezoneAssumed], $noGps->flags);

        $phoneSoftware = $this->verify(new PhotoMetadata(true, CarbonImmutable::parse('2026-09-15 07:05:00', 'UTC'), true, null, self::PORT_LAT, self::PORT_LNG, software: 'iOS 17.6.1'));
        $this->assertSame(PhotoVerificationStatus::Consistent, $phoneSoftware->status);
    }
}
