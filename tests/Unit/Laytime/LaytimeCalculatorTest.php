<?php

declare(strict_types=1);

namespace Tests\Unit\Laytime;

use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Domain\Laytime\Exceptions\LaytimeNotPossible;
use App\Domain\Laytime\Services\LaytimeCalculator;
use App\Domain\Laytime\ValueObjects\LaytimeAllowance;
use App\Domain\Laytime\ValueObjects\LaytimeInputs;
use App\Domain\Laytime\ValueObjects\LaytimePeriod;
use App\Domain\Laytime\ValueObjects\LaytimeResult;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use Carbon\CarbonImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Figures worked out by hand (minutes) and checked with bc. Times are UTC; Iskenderun is UTC+3.
 */
final class LaytimeCalculatorTest extends TestCase
{
    private function t(string $utc): CarbonImmutable
    {
        return CarbonImmutable::parse($utc, 'UTC');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function inputs(array $overrides = []): LaytimeInputs
    {
        return new LaytimeInputs(...array_merge([
            'zone' => new DateTimeZone('Europe/Istanbul'),
            'basis' => LaytimeBasis::Shinc,
            // 10,000 t at 5,000 t per day = 2 days = 2,880 minutes
            'allowance' => LaytimeAllowance::atRate(Quantity::of('10000', UnitOfMeasure::MetricTonne), Quantity::of('5000', UnitOfMeasure::MetricTonne)),
            'norTenderedAt' => $this->t('2026-09-07 05:00'),
            'noticeHours' => 6,
            'commencedAt' => $this->t('2026-09-07 12:00'),
            'completedAt' => $this->t('2026-09-09 17:00'),
            'periods' => [
                new LaytimePeriod($this->t('2026-09-07 20:00'), $this->t('2026-09-07 23:00'), 'weather_stoppage', LaytimeEffect::Excluded, 'sof:1'),
                new LaytimePeriod($this->t('2026-09-08 02:00'), $this->t('2026-09-08 04:00'), 'awaiting_trucks', LaytimeEffect::Counts, 'sof:2'),
            ],
            'now' => $this->t('2026-09-15 12:00'),
            'demurrageRatePerDay' => Money::of('12000', 'USD'),
            'despatchRatePerDay' => Money::of('6000', 'USD'),
            'confidences' => [DataConfidence::Confirmed, DataConfidence::Confirmed],
        ], $overrides));
    }

    private function calculate(array $overrides = []): LaytimeResult
    {
        return (new LaytimeCalculator)->calculate($this->inputs($overrides));
    }

    #[Test]
    public function laytime_expires_after_notice_time_counting_and_excepted_weather_then_runs_on_demurrage(): void
    {
        $r = $this->calculate();

        $this->assertSame(ReconciliationStage::Final, $r->stage);
        $this->assertSame('2026-09-07 11:00', $r->laytimeCommencedAt->format('Y-m-d H:i'));
        $this->assertSame(2880, $r->allowedMinutes);
        $this->assertSame([2880, 180, 0], [$r->usedMinutes, $r->exceptedMinutes, $r->remainingMinutes]);
        // 540 counted before the rain, 180 excepted, then 2,340 more = 39 h → 9 Sep 14:00
        $this->assertSame('2026-09-09 14:00', $r->laytimeExpiredAt?->format('Y-m-d H:i'));
        $this->assertSame(180, $r->demurrageMinutes);
        $this->assertSame('1500.0000', $r->demurrage?->toStorage());
        $this->assertSame([0, '0.0000'], [$r->despatchMinutes, $r->despatch?->toStorage()]);

        $this->assertSame([
            ['before_laytime', '05:00', '11:00', []],
            ['counting', '11:00', '20:00', []],
            ['excepted', '20:00', '23:00', ['weather_stoppage']],
            ['counting', '23:00', '14:00', []],
            ['demurrage', '14:00', '17:00', []],
        ], array_map(fn ($s) => [$s->kind->value, $s->from->format('H:i'), $s->to->format('H:i'), $s->reasons], $r->segments));
        $this->assertSame(64, strlen($r->inputHash));
    }

    #[Test]
    public function completing_early_earns_despatch_on_laytime_saved(): void
    {
        $r = $this->calculate(['completedAt' => $this->t('2026-09-08 23:00')]);

        // 540 + 1,440 = 1,980 used; 900 saved × 6,000 USD / 1,440
        $this->assertSame([1980, 900, 900, 0], [$r->usedMinutes, $r->remainingMinutes, $r->despatchMinutes, $r->demurrageMinutes]);
        $this->assertNull($r->laytimeExpiredAt);
        $this->assertSame('3750.0000', $r->despatch?->toStorage());
        $this->assertSame('0.0000', $r->demurrage?->toStorage());
    }

    #[Test]
    public function work_before_notice_expiry_starts_laytime_and_provisional_runs_until_now_without_despatch(): void
    {
        $r = $this->calculate(['commencedAt' => $this->t('2026-09-07 08:00'), 'completedAt' => null, 'now' => $this->t('2026-09-08 08:00'), 'periods' => []]);

        $this->assertSame(ReconciliationStage::Provisional, $r->stage);
        $this->assertSame('2026-09-07 08:00', $r->laytimeCommencedAt->format('Y-m-d H:i'));
        $this->assertSame([1440, 1440, 0], [$r->usedMinutes, $r->remainingMinutes, $r->despatchMinutes]);
        $this->assertContains('work_before_notice_expired', $r->notes);
    }

    #[Test]
    public function sundays_are_excepted_in_port_local_time_under_shex(): void
    {
        // Laytime from Saturday 12 Sep 20:00 local (17:00 UTC), 1 day allowed; Sunday 13 Sep local = 12 Sep 21:00 – 13 Sep 21:00 UTC
        $r = $this->calculate([
            'basis' => LaytimeBasis::Shexeiu, 'allowance' => LaytimeAllowance::fixedHours('24'), 'noticeHours' => 0,
            'norTenderedAt' => $this->t('2026-09-12 17:00'), 'commencedAt' => $this->t('2026-09-12 17:00'), 'completedAt' => $this->t('2026-09-14 19:00'), 'periods' => [],
        ]);

        $this->assertSame([1440, 1440, 120], [$r->usedMinutes, $r->exceptedMinutes, $r->demurrageMinutes]);
        $this->assertSame('2026-09-14 17:00', $r->laytimeExpiredAt?->format('Y-m-d H:i'));
        $this->assertSame('1000.0000', $r->demurrage?->toStorage());
        $this->assertSame(['sunday'], $r->segments[1]->reasons);
        $this->assertContains('holidays_not_configured', $r->notes);
    }

    #[Test]
    public function under_shexuu_sunday_time_counts_when_work_goes_on_and_saturdays_count_except_under_sshex(): void
    {
        $base = [
            'allowance' => LaytimeAllowance::fixedHours('72'), 'noticeHours' => 0,
            'norTenderedAt' => $this->t('2026-09-11 21:00'), 'commencedAt' => $this->t('2026-09-11 21:00'), 'completedAt' => $this->t('2026-09-13 21:00'),
            // Rain on Sunday 13 Sep, 06:00–10:00 local (03:00–07:00 UTC), counted by the charter party.
            'periods' => [new LaytimePeriod($this->t('2026-09-13 03:00'), $this->t('2026-09-13 07:00'), 'other_stoppage', LaytimeEffect::Counts)],
        ];

        // Saturday 12 Sep (local) = 11 Sep 21:00 – 12 Sep 21:00 UTC; Sunday = 12 Sep 21:00 – 13 Sep 21:00 UTC
        $shexuu = $this->calculate([...$base, 'basis' => LaytimeBasis::Shexuu]);
        $this->assertSame([2640, 240], [$shexuu->usedMinutes, $shexuu->exceptedMinutes], 'Only the stopped Sunday hours are excepted.');

        $sshex = $this->calculate([...$base, 'basis' => LaytimeBasis::Sshex]);
        $this->assertSame([0, 2880], [$sshex->usedMinutes, $sshex->exceptedMinutes]);

        $shinc = $this->calculate([...$base, 'basis' => LaytimeBasis::Shinc]);
        $this->assertSame([2880, 0], [$shinc->usedMinutes, $shinc->exceptedMinutes]);
    }

    #[Test]
    public function once_on_demurrage_exceptions_no_longer_apply_and_missing_facts_are_named(): void
    {
        $r = $this->calculate(['periods' => [new LaytimePeriod($this->t('2026-09-09 15:00'), $this->t('2026-09-09 16:00'), 'weather_stoppage', LaytimeEffect::Excluded)]]);
        // No exception before expiry now: 2,880 counted from 11:00 on 7 Sep → expires 9 Sep 11:00; rain at 15:00 is demurrage.
        $this->assertSame('2026-09-09 11:00', $r->laytimeExpiredAt?->format('Y-m-d H:i'));
        $this->assertSame([360, 0], [$r->demurrageMinutes, $r->exceptedMinutes]);

        $noRate = $this->calculate(['demurrageRatePerDay' => null]);
        $this->assertNull($noRate->demurrage);
        $this->assertContains('no_demurrage_rate', $noRate->notes);

        // 18,500 t at 8,000 t/day = 2.3125 days = 3,330 minutes
        $this->assertSame(3330, LaytimeAllowance::atRate(Quantity::of('18500', UnitOfMeasure::MetricTonne), Quantity::of('8000', UnitOfMeasure::MetricTonne))->minutes());

        $this->expectException(LaytimeNotPossible::class);
        $this->calculate(['norTenderedAt' => null, 'commencedAt' => null]);
    }
}
