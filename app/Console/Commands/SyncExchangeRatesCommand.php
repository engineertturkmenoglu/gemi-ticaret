<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Integrations\Actions\SyncExchangeRates;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Pulls the published rates for a date (today by default, or the last few days with --days) into the platform
 * rate table. Safe to run repeatedly: the same day updates the same rows.
 */
final class SyncExchangeRatesCommand extends Command
{
    protected $signature = 'cargoflow:sync-exchange-rates {--date= : A single date, YYYY-MM-DD} {--days=1 : How many days back from today}';

    protected $description = 'Fetch published exchange rates into the platform rate table';

    public function handle(SyncExchangeRates $sync): int
    {
        $dates = $this->option('date') !== null
            ? [CarbonImmutable::parse((string) $this->option('date'), 'UTC')->startOfDay()]
            : $this->recentDays(max(1, (int) $this->option('days')));

        $failed = false;
        foreach ($dates as $date) {
            try {
                $result = $sync($date);
                $this->line($date->toDateString().': '.$result['outcome']->value.' ('.$result['written'].')');
            } catch (IntegrationUnavailable $failure) {
                $failed = true;
                $this->warn($date->toDateString().': '.$failure->reasonKey.' '.(string) $failure->detail);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * @return list<CarbonImmutable>
     */
    private function recentDays(int $days): array
    {
        $today = CarbonImmutable::now('UTC')->startOfDay();

        return array_map(fn (int $back) => $today->subDays($back), range($days - 1, 0));
    }
}
