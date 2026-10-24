<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Finance\Actions\SaveCarrierRate;
use App\Domain\Finance\DTOs\CarrierRateData;
use App\Domain\Finance\Enums\RateBasis;
use App\Domain\Money\Actions\SaveExchangeRate;
use App\Domain\Reconciliation\Enums\TransportMode;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * What every money figure in the demo is converted and measured with, seeded before anything is booked: a year of
 * central bank rates (every working day for the last four months, every week before that) and the carriers'
 * tariffs — last year's and this year's.
 *
 * The lira loses about a fifth against the dollar over the year and drifts back a little in the last week, so a cost
 * booked earlier is worth something else today — which is exactly what the P&L's FX line has to show.
 */
class DemoFinanceReferenceSeeder extends Seeder
{
    /** USD/TRY a year ago and four days ago; in between the rate moves along a straight line with a small wobble. */
    private const string TRY_YEAR_AGO = '34.2000';

    private const string TRY_FOUR_DAYS_AGO = '41.8000';

    /** Days the series reaches back. */
    private const int YEAR = 400;

    public function run(TenantContext $tenant, SaveExchangeRate $saveRate, SaveCarrierRate $saveTariff): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $finance = User::query()->where('email', 'finance@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($atlas, $finance, $saveRate, $saveTariff): void {
            $today = CarbonImmutable::parse(CarbonImmutable::now($atlas->default_timezone)->toDateString(), 'UTC');

            // The last few days, as the finance desk keyed them in from the bulletin.
            foreach ([0 => '40.9000', 1 => '41.1500', 2 => '41.6400', 3 => '41.8000'] as $back => $rate) {
                $saveRate($finance, 'USD', 'TRY', $rate, $today->subDays($back), 'TCMB');
                $saveRate($finance, 'USD', 'EUR', '0.9050', $today->subDays($back), 'ECB');
            }

            $from = BigDecimal::of(self::TRY_YEAR_AGO);
            $span = BigDecimal::of(self::TRY_FOUR_DAYS_AGO)->minus($from);
            for ($back = 4; $back <= self::YEAR; $back++) {
                $day = $today->subDays($back);
                // Working days for the last four months; Mondays only before that (the lookup falls back up to a week).
                if ($day->isWeekend() || ($back > 120 && ! $day->isMonday())) {
                    continue;
                }
                $progress = BigDecimal::of(self::YEAR - $back)->dividedBy(self::YEAR - 4, 6, RoundingMode::HalfUp);
                $wobble = BigDecimal::of((($back * 37) % 21) - 10)->dividedBy(100, 2);
                $usdTry = $from->plus($span->multipliedBy($progress))->plus($wobble)->toScale(4, RoundingMode::HalfUp);
                $usdEur = BigDecimal::of('0.9300')->minus(BigDecimal::of('0.0250')->multipliedBy($progress))->plus(BigDecimal::of((($back * 13) % 9) - 4)->dividedBy(1000, 3))->toScale(4, RoundingMode::HalfUp);

                $saveRate($finance, 'USD', 'TRY', (string) $usdTry, $day, 'TCMB');
                $saveRate($finance, 'USD', 'EUR', (string) $usdEur, $day, 'ECB');
            }

            // Truck tariffs per tonne: what inland haulage is expected to cost, last year's and this year's.
            $anadolu = Counterparty::query()->where('name', 'Anadolu Lojistik')->sole();
            $hatay = Counterparty::query()->where('name', 'Hatay Nakliyat')->sole();
            $renewed = $today->subMonths(3);
            $saveTariff($finance, new CarrierRateData(carrier: $anadolu, mode: TransportMode::Truck, basis: RateBasis::PerTonne,
                amount: '11.9000', currency: 'USD', validFrom: $today->subMonths(15), validTo: $renewed->subDay(), minimumCharge: '360.0000', notes: 'Framework agreement 2025, Iskenderun port → steel works.'));
            $saveTariff($finance, new CarrierRateData(carrier: $anadolu, mode: TransportMode::Truck, basis: RateBasis::PerTonne,
                amount: '12.5000', currency: 'USD', validFrom: $renewed, minimumCharge: '380.0000', notes: 'Framework agreement 2026, Iskenderun port → steel works.'));
            $saveTariff($finance, new CarrierRateData(carrier: $hatay, mode: TransportMode::Truck, basis: RateBasis::PerTonne,
                amount: '11.4000', currency: 'USD', validFrom: $today->subMonths(15), validTo: $renewed->subDay(), notes: 'Spot agreement 2025, same route.'));
            $saveTariff($finance, new CarrierRateData(carrier: $hatay, mode: TransportMode::Truck, basis: RateBasis::PerTonne,
                amount: '11.8000', currency: 'USD', validFrom: $renewed, notes: 'Spot agreement, same route.'));
        });
    }
}
