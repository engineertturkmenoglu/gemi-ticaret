<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Domain\Time\Services\DisplayTime;
use App\Domain\Time\Services\TimezoneResolver;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TimezoneDisplayTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_application_and_database_store_utc(): void
    {
        $this->assertSame('UTC', config('app.timezone'));
        $this->assertSame('+00:00', \DB::selectOne('select @@session.time_zone as tz')->tz);
    }

    #[Test]
    public function viewer_zone_prefers_user_override_then_company_then_utc(): void
    {
        $resolver = app(TimezoneResolver::class);
        $company = Company::factory()->make(['default_timezone' => 'Europe/Istanbul']);

        $this->assertSame('America/New_York', $resolver->forViewer(User::factory()->make(['timezone' => 'America/New_York']), $company)->getName());
        $this->assertSame('Europe/Istanbul', $resolver->forViewer(User::factory()->make(['timezone' => null]), $company)->getName());
        $this->assertSame('Europe/Istanbul', $resolver->forViewer(User::factory()->make(['timezone' => 'Not/AZone']), $company)->getName());
        $this->assertSame('UTC', $resolver->forViewer(User::factory()->make(), null)->getName());
    }

    #[Test]
    public function port_events_use_the_port_zone_regardless_of_the_viewer(): void
    {
        $resolver = app(TimezoneResolver::class);
        $viewer = User::factory()->make(['timezone' => 'America/New_York']);

        $this->assertSame('Europe/Rome', $resolver->forPortEvent('Europe/Rome', $viewer)->getName());
        $this->assertSame('America/New_York', $resolver->forPortEvent(null, $viewer)->getName());
    }

    #[Test]
    public function formatting_converts_utc_instants_including_daylight_saving(): void
    {
        $display = app(DisplayTime::class);
        $ny = new \DateTimeZone('America/New_York');
        $istanbul = new \DateTimeZone('Europe/Istanbul');

        $summer = CarbonImmutable::parse('2026-07-01 12:00:00', 'UTC');
        $winter = CarbonImmutable::parse('2026-01-15 12:00:00', 'UTC');

        $this->assertSame('1 Jul 2026 08:00 (GMT-04:00)', $display->format($summer, $ny));
        $this->assertSame('15 Jan 2026 07:00 (GMT-05:00)', $display->format($winter, $ny));
        // Türkiye has no DST: UTC+3 all year.
        $this->assertSame('1 Jul 2026 15:00 (GMT+03:00)', $display->format($summer, $istanbul));
        $this->assertSame('15 Jan 2026 15:00 (GMT+03:00)', $display->format($winter, $istanbul));
        $this->assertSame('2026-07-01T12:00:00.000000Z', $display->iso($summer));

        app()->setLocale('tr');
        $this->assertSame('15 Oca 2026 15:00 (GMT+03:00)', $display->format($winter, $istanbul));
    }

    #[Test]
    public function the_instant_is_unchanged_by_display_conversion(): void
    {
        $instant = CarbonImmutable::parse('2026-03-29 00:30:00', 'UTC');

        $local = app(DisplayTime::class)->local($instant, new \DateTimeZone('Europe/Rome'));

        $this->assertTrue($local->equalTo($instant));
        $this->assertSame('UTC', $instant->getTimezone()->getName());
    }
}
