<?php

declare(strict_types=1);

namespace App\Domain\Laytime\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Laytime\Exceptions\InvalidLaytime;
use App\Domain\Laytime\Services\LaytimeCalculator;
use App\Domain\Laytime\Services\LaytimeInputsLoader;
use App\Domain\Money\Exceptions\InvalidExchangeRate;
use App\Domain\Money\Services\TransactionRate;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Sof\Enums\PortSide;
use App\Models\LaytimeCalculation;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;

/**
 * Stores the current laytime calculation with the inputs it used. Identical inputs reuse the latest one.
 */
final readonly class SaveLaytimeCalculation
{
    public function __construct(
        private ConnectionInterface $db,
        private LaytimeInputsLoader $loader,
        private LaytimeCalculator $calculator,
        private AuditLogger $audit,
        private TransactionRate $rates,
        private TenantContext $tenant,
    ) {}

    /**
     * @return array{calculation: LaytimeCalculation, created: bool}
     */
    public function __invoke(User $actor, Operation $operation, PortSide $side, ?string $exchangeRate = null): array
    {
        $loaded = $this->loader->load($operation, $side);
        $result = $this->calculator->calculate($loaded->inputs);

        // Demurrage is money too: it is valued at the rate whoever closed the calculation chose, and
        // failing that at the rate stored for the day the laytime ended.
        $currency = $result->demurrage !== null ? $result->demurrage->currency : $result->despatch?->currency;
        $reporting = $this->tenant->requireCompany()->reporting_currency;
        try {
            $booked = $currency === null ? null : $this->rates->resolve($currency, $reporting, $result->endedAt, $exchangeRate);
        } catch (InvalidExchangeRate) {
            throw new InvalidLaytime('exchange_rate', 'laytime.errors.exchange_rate');
        }

        return $this->db->transaction(function () use ($actor, $operation, $side, $loaded, $result, $booked, $reporting, $exchangeRate): array {
            Operation::query()->whereKey($operation->id)->lockForUpdate()->first();

            $latest = LaytimeCalculation::query()->where('operation_id', $operation->id)->where('port_side', $side)->latest('id')->first();
            if ($latest !== null && $latest->input_hash === $result->inputHash && $latest->engine_version === $result->engineVersion) {
                // The figures are the same, but somebody may be re-valuing them at a different rate.
                if ($exchangeRate !== null && trim($exchangeRate) !== '' && $booked !== null) {
                    $latest->forceFill([
                        'exchange_rate' => $booked->rate->rate->toScale(ExchangeRate::SCALE)->toString(),
                        'exchange_rate_to' => $reporting,
                        'exchange_rate_source' => $booked->rate->source,
                    ])->save();
                }

                return ['calculation' => $latest, 'created' => false];
            }

            $in = $loaded->inputs;
            $calculation = new LaytimeCalculation;
            LaytimeCalculation::withoutGenericAudit(fn () => $calculation->forceFill([
                'operation_id' => $operation->id,
                'port_side' => $side,
                'contract_id' => $loaded->contract->id,
                'engine_version' => $result->engineVersion,
                'stage' => $result->stage,
                'input_hash' => $result->inputHash,
                'fingerprint' => $result->fingerprint(),
                'laytime_commenced_at' => $result->laytimeCommencedAt,
                'ended_at' => $result->endedAt,
                'laytime_expired_at' => $result->laytimeExpiredAt,
                'allowed_minutes' => $result->allowedMinutes,
                'used_minutes' => $result->usedMinutes,
                'remaining_minutes' => $result->remainingMinutes,
                'demurrage_minutes' => $result->demurrageMinutes,
                'despatch_minutes' => $result->despatchMinutes,
                'demurrage_amount' => $result->demurrage?->toStorage(),
                'despatch_amount' => $result->despatch?->toStorage(),
                'currency' => $result->demurrage !== null ? $result->demurrage->currency : $result->despatch?->currency,
                'confidence' => $result->confidence,
                'exchange_rate' => $booked?->rate->rate->toScale(ExchangeRate::SCALE)->toString(),
                'exchange_rate_to' => $booked !== null ? $reporting : null,
                'exchange_rate_source' => $booked?->rate->source,
                'inputs' => [
                    'contract' => $loaded->contract->reference,
                    'basis' => $in->basis->value,
                    'allowance' => $in->allowance->canonical(),
                    'allowed_minutes' => $in->allowance->minutes(),
                    'nor_tendered_at' => $in->norTenderedAt?->toIso8601ZuluString(),
                    'notice_hours' => $in->noticeHours,
                    'commenced_at' => $in->commencedAt?->toIso8601ZuluString(),
                    'completed_at' => $in->completedAt?->toIso8601ZuluString(),
                    'periods' => array_map(fn ($p) => $p->canonical(), $in->periods),
                    'demurrage_rate' => $in->demurrageRatePerDay?->jsonSerialize(),
                    'despatch_rate' => $in->despatchRatePerDay?->jsonSerialize(),
                    'overrides' => $in->overrides,
                    'calculated_at' => $in->now->toIso8601ZuluString(),
                ],
                'result' => $result->jsonSerialize(),
                'calculated_by_user_id' => $actor->id,
            ])->save());

            $this->audit->record(AuditEvent::LaytimeCalculated, $calculation, [], [
                'stage' => $result->stage->value, 'used_minutes' => $result->usedMinutes, 'demurrage_minutes' => $result->demurrageMinutes,
                'demurrage' => $result->demurrage?->toStorage(), 'despatch' => $result->despatch?->toStorage(),
            ], metadata: ['operation' => $operation->ulid, 'side' => $side->value, 'input_hash' => $result->inputHash, 'fingerprint' => $calculation->fingerprint, 'overrides' => count($in->overrides)], actor: $actor);

            return ['calculation' => $calculation, 'created' => true];
        });
    }
}
