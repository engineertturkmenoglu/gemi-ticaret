<?php

declare(strict_types=1);

namespace App\Domain\Cases\Actions;

use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Exceptions\InvalidCase;
use App\Domain\Money\Exceptions\InvalidExchangeRate;
use App\Domain\Money\Services\TransactionRate;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Models\CaseFile;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * Edits the descriptive and monetary details of a case. The recovered amount is not editable: it is the
 * sum of recorded recoveries. Closed cases are read-only until reopened.
 */
final readonly class SaveCaseDetails
{
    public function __construct(
        private ConnectionInterface $db,
        private TransactionRate $rates,
        private TenantContext $tenant,
    ) {}

    public function __invoke(User $actor, CaseFile $case, CaseData $data): CaseFile
    {
        if ($case->status->isClosed()) {
            throw new InvalidCase('status', 'cases.errors.closed');
        }
        $this->assertValid($data);
        if ($data->currency !== $case->currency && BigDecimal::of($case->amount_recovered)->isPositive()) {
            throw new InvalidCase('currency', 'cases.errors.currency_locked');
        }

        return $this->db->transaction(function () use ($case, $data): CaseFile {
            $case->forceFill($this->attributes($data, null, $case))->save();

            return $case;
        });
    }

    public function assertValid(CaseData $data): void
    {
        if (mb_strlen(trim($data->title)) < 3) {
            throw new InvalidCase('title', 'cases.errors.title');
        }
        try {
            Money::zero($data->currency);
        } catch (Throwable) {
            throw new InvalidCase('currency', 'cases.errors.currency');
        }
        foreach (['amount_detected' => $data->amountDetected, 'amount_claimed' => $data->amountClaimed] as $field => $amount) {
            if ($amount !== null && (BigDecimal::of($amount)->isNegative() || BigDecimal::of($amount)->getScale() > Money::SCALE)) {
                throw new InvalidCase($field, 'cases.errors.amount');
            }
        }
        if ($data->quantity !== null && $data->quantity->base->isNegative()) {
            throw new InvalidCase('quantity', 'cases.errors.quantity');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function attributes(CaseData $data, ?CarbonImmutable $on = null, ?CaseFile $case = null): array
    {
        // The rate the claim is valued at: what a person chose, else the rate stored for that day.
        $reporting = $this->tenant->requireCompany()->reporting_currency;
        try {
            $rate = $this->rates->resolve($data->currency, $reporting, $on ?? CarbonImmutable::now('UTC'), $data->exchangeRate, $case?->bookedRate());
        } catch (InvalidExchangeRate) {
            throw new InvalidCase('exchange_rate', 'cases.errors.exchange_rate');
        }

        return [
            'type' => $data->type,
            'direction' => $data->direction,
            'title' => trim($data->title),
            'description' => $data->description !== null && trim($data->description) !== '' ? trim($data->description) : null,
            'counterparty_id' => $data->counterparty?->id,
            'owner_user_id' => $data->owner?->id,
            'currency' => strtoupper($data->currency),
            'amount_detected' => $data->amountDetected !== null ? Money::of($data->amountDetected, $data->currency)->toStorage() : null,
            'amount_claimed' => $data->amountClaimed !== null ? Money::of($data->amountClaimed, $data->currency)->toStorage() : null,
            'dimension' => $data->quantity?->dimension,
            'quantity_base' => $data->quantity?->toStorage(),
            'time_bar_on' => $data->timeBarOn,
            'exchange_rate' => $rate?->rate->rate->toScale(ExchangeRate::SCALE)->toString(),
            'exchange_rate_to' => $rate !== null ? $reporting : null,
            'exchange_rate_source' => $rate?->rate->source,
        ];
    }
}
