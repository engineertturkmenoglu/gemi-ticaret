<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Actions;

use App\Domain\Integrations\Contracts\ExchangeRateFeed;
use App\Domain\Integrations\Enums\IntegrationOutcome;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Integrations\Services\IntegrationLog;
use App\Models\CurrencyRate;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Pulls a day's published rates into the platform rate table, where every company can read them and any
 * company's own rate of the same day and source still wins (ADR-047).
 *
 * The rate keeps the source and date the bulletin gave it — never today's date for yesterday's figure — and
 * re-running the same day updates the same rows rather than adding a second opinion. A day the source did not
 * publish is recorded as such, not as a failure.
 */
final readonly class SyncExchangeRates
{
    public const string INTEGRATION = 'exchange_rates';

    public function __construct(
        private ExchangeRateFeed $feed,
        private IntegrationLog $log,
        private TenantContext $tenant,
        private ConnectionInterface $db,
    ) {}

    /**
     * @return array{written: int, outcome: IntegrationOutcome}
     */
    public function __invoke(CarbonImmutable $date, ?User $actor = null): array
    {
        $startedAt = hrtime(true);
        $subject = $date->toDateString();

        if (! $this->feed->isConfigured()) {
            $failure = IntegrationUnavailable::notConfigured($this->feed->name());
            $this->log->record(self::INTEGRATION, $this->feed->name(), 'fetch', IntegrationOutcome::Skipped, $subject, failure: $failure, actor: $actor, platform: true);

            throw $failure;
        }

        try {
            $rates = $this->feed->ratesFor($date);
        } catch (IntegrationUnavailable $failure) {
            $this->log->record(self::INTEGRATION, $this->feed->name(), 'fetch', IntegrationOutcome::Failed, $subject,
                latencyMs: $this->elapsed($startedAt), failure: $failure, actor: $actor, platform: true);

            throw $failure;
        }

        $written = $this->tenant->runAsSystem(fn (): int => $this->db->transaction(function () use ($rates): int {
            $written = 0;
            foreach ($rates as $rate) {
                $existing = CurrencyRate::query()->whereNull('company_id')
                    ->where('base_currency', $rate->base)->where('quote_currency', $rate->quote)
                    ->where('rate_date', $rate->date->toDateString())->where('source', $rate->source)
                    ->lockForUpdate()->first();

                $model = $existing ?? new CurrencyRate;
                $model->forceFill([
                    'company_id' => null,
                    'base_currency' => $rate->base,
                    'quote_currency' => $rate->quote,
                    'rate' => $rate->rate->toString(),
                    'rate_date' => $rate->date->toDateString(),
                    'source' => $rate->source,
                    'notes' => null,
                ])->save();
                $written++;
            }

            return $written;
        }));

        $outcome = $written > 0 ? IntegrationOutcome::Succeeded : IntegrationOutcome::Empty;
        $this->log->record(self::INTEGRATION, $this->feed->name(), 'fetch', $outcome, $subject,
            items: $written, latencyMs: $this->elapsed($startedAt), actor: $actor, platform: true);

        return ['written' => $written, 'outcome' => $outcome];
    }

    private function elapsed(float|int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
