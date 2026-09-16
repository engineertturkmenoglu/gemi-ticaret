<?php

declare(strict_types=1);

namespace App\Domain\Cases\Services;

use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\DTOs\CaseDraft;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Invoicing\Services\InvoiceReconciliation;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Services\ContractPriceResolver;
use App\Models\Anomaly;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\LaytimeCalculation;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\PhotoEvidence;
use App\Models\ReconciliationRun;
use App\Models\TransportLeg;
use App\Support\Tenancy\TenantContext;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Proposes a case from what was detected: type, counterparty, quantity and value at stake, and the
 * evidence pack. Amounts are calculated, never guessed; the user confirms or edits before saving.
 */
final readonly class CaseDraftFactory
{
    public function __construct(
        private ContractPriceResolver $prices,
        private TenantContext $tenant,
    ) {}

    public function blank(Operation $operation): CaseDraft
    {
        return new CaseDraft($operation, new CaseData(CaseType::Other, '', $this->tenant->requireCompany()->reporting_currency), []);
    }

    public function fromAnomaly(Anomaly $anomaly): CaseDraft
    {
        $operation = $anomaly->operation;
        $subject = $anomaly->subject;
        $evidence = [$anomaly];
        $leg = match (true) {
            $subject instanceof TransportLeg => $subject,
            $subject instanceof MeasurementEvent => $subject->leg,
            $subject instanceof PhotoEvidence => $subject->measurement->leg,
            default => null,
        };
        if ($leg !== null) {
            $evidence[] = $leg;
            foreach ($leg->measurements()->whereNull('superseded_at')->with('photoEvidence')->get() as $measurement) {
                $evidence[] = $measurement;
                foreach ($measurement->photoEvidence as $photo) {
                    $evidence[] = $photo;
                }
            }
        } elseif ($subject instanceof Model) {
            $evidence[] = $subject;
        }

        $counterparty = match (true) {
            $leg !== null => $leg->carrier,
            $subject instanceof Contract => $subject->counterparty,
            default => $operation->supplier,
        };

        $quantity = $anomaly->quantity();
        $atStake = $quantity !== null && $quantity->base->isNegative() ? Quantity::fromStorage((string) $quantity->base->negated(), $quantity->dimension) : $quantity;
        [$amount, $currency] = $this->valuation($operation, $anomaly->rule === AnomalyRule::LegGain ? null : $atStake);
        $type = CaseType::suggestedFor($anomaly->rule);
        $direction = ClaimDirection::Receivable;

        // Loading below a contract minimum: valued at that contract's own price (the freight rate for a charter party).
        if ($subject instanceof Contract && $atStake !== null) {
            [$type, $direction] = match ($subject->contract_type) {
                ContractType::VoyageCharter, ContractType::ContractOfAffreightment => [CaseType::Deadfreight, ClaimDirection::Payable],
                ContractType::Sales => [CaseType::Other, ClaimDirection::Payable],
                default => [CaseType::SupplierShortLoad, ClaimDirection::Receivable],
            };
            $unit = UnitOfMeasure::tryFrom((string) $subject->price_unit);
            $price = $subject->unitPrice();
            if ($subject->price_basis === PriceBasis::Fixed && $price !== null && $unit !== null && $unit->dimension() === $atStake->dimension) {
                $amount = $atStake->in($unit, 9)->multipliedBy($price->amount)->toScale(Money::SCALE, RoundingMode::HalfUp)->toString();
                $currency = $price->currency;
            } else {
                [$amount, $currency] = [null, $this->tenant->requireCompany()->reporting_currency];
            }
        }

        $title = $anomaly->rule->label().(isset($anomaly->context['vehicle']) ? ' · '.$anomaly->context['vehicle'].' #'.$anomaly->context['sequence'] : '');

        return new CaseDraft($operation, new CaseData(
            type: $type,
            title: mb_substr($title, 0, 200),
            currency: $currency,
            description: $anomaly->description(),
            counterparty: $counterparty,
            amountDetected: $amount,
            quantity: $atStake,
            direction: $direction,
        ), $this->unique($evidence), 'anomaly');
    }

    public function fromRun(ReconciliationRun $run): CaseDraft
    {
        $operation = $run->operation;
        $evidence = [$run];
        foreach ((array) ($run->result['breakdown'] ?? []) as $line) {
            foreach ((array) ($line['evidence'] ?? []) as $ref) {
                if (($ref['type'] ?? null) === 'measurement_event' && is_string($ref['id'] ?? null)) {
                    $figure = MeasurementEvent::query()->where('ulid', $ref['id'])->where('operation_id', $operation->id)->first();
                    if ($figure !== null) {
                        $evidence[] = $figure;
                    }
                }
            }
        }

        $variance = $run->variance();
        $shortage = $variance->base->isNegative() ? Quantity::fromStorage((string) $variance->base->negated(), $variance->dimension) : null;
        $exposure = $run->exposure();

        return new CaseDraft($operation, new CaseData(
            type: CaseType::SupplierShortLoad,
            title: mb_substr(__('cases.draft.run_title', ['comparison' => __('reconciliation.comparisons.'.($run->result['headline'] ?? 'outturn_vs_bl'))]), 0, 200),
            currency: $exposure !== null ? $exposure->currency : $this->tenant->requireCompany()->reporting_currency,
            description: __('cases.draft.run_description', ['pct' => $run->variance_pct, 'stage' => $run->stage->label(), 'fingerprint' => substr($run->fingerprint, 0, 12)]),
            counterparty: $operation->supplier,
            amountDetected: $exposure !== null && ! $exposure->isZero() ? $exposure->toStorage() : null,
            quantity: $shortage,
        ), $this->unique($evidence), 'reconciliation_run');
    }

    /**
     * Demurrage (or despatch) from a saved laytime calculation. Direction follows who pays under the terms: under a
     * charter party or purchase contract we pay demurrage (payable), under a sales contract the buyer does
     * (receivable); despatch runs the other way. The time bar counts from completion in port local time.
     */
    public function fromLaytime(LaytimeCalculation $calculation): CaseDraft
    {
        $operation = $calculation->operation;
        $contract = $calculation->contract;
        $despatch = $calculation->demurrage_minutes === 0 && $calculation->despatch_minutes > 0;
        $weReceiveDemurrage = $contract?->contract_type === ContractType::Sales;
        $direction = ($weReceiveDemurrage xor $despatch) ? ClaimDirection::Receivable : ClaimDirection::Payable;
        $amount = $despatch ? $calculation->despatch() : $calculation->demurrage();

        $timeBar = null;
        $completed = $calculation->inputs['completed_at'] ?? null;
        if (is_string($completed) && $contract?->claim_time_bar_days !== null) {
            $local = CarbonImmutable::parse($completed, 'UTC')->setTimezone($operation->portFor($calculation->port_side)->zone());
            $timeBar = CarbonImmutable::parse($local->toDateString(), 'UTC')->addDays($contract->claim_time_bar_days);
        }

        $evidence = [$calculation];
        foreach ($operation->documents()->whereIn('document_type', [DocumentType::StatementOfFacts, DocumentType::NoticeOfReadiness])->get() as $document) {
            $evidence[] = $document;
        }

        return new CaseDraft($operation, new CaseData(
            type: CaseType::Demurrage,
            title: mb_substr(__($despatch ? 'cases.draft.despatch_title' : 'cases.draft.demurrage_title', ['operation' => $operation->reference, 'contract' => $contract !== null ? $contract->reference : '—']), 0, 200),
            currency: $amount !== null ? $amount->currency : $this->tenant->requireCompany()->reporting_currency,
            description: __('cases.draft.laytime_description', ['stage' => $calculation->stage->label(), 'fingerprint' => substr($calculation->fingerprint, 0, 12)]),
            counterparty: $contract?->counterparty,
            amountDetected: $amount?->toStorage(),
            amountClaimed: $direction === ClaimDirection::Receivable ? $amount?->toStorage() : null,
            timeBarOn: $timeBar,
            direction: $direction,
        ), $this->unique($evidence), 'laytime_calculation', $calculation, $contract);
    }

    /**
     * An overbilled received invoice: we claim the difference back from the counterparty.
     */
    public function fromInvoice(Invoice $invoice, InvoiceReconciliation $check): CaseDraft
    {
        $operation = $invoice->loadMissing(['operation', 'counterparty'])->operation;
        $overbilled = array_values(array_filter($check->for($invoice)['comparisons'], fn ($comparison) => $comparison->isOverbilled()));
        $amount = null;
        foreach ($overbilled as $comparison) {
            $variance = $comparison->variance;
            if ($variance === null) {
                continue;
            }
            $amount = $amount === null ? $variance : $amount->plus($variance);
        }

        return new CaseDraft($operation, new CaseData(
            type: CaseType::InvoiceOverbilling,
            title: mb_substr(__('cases.draft.invoice_title', ['number' => $invoice->number, 'counterparty' => $invoice->counterparty->name]), 0, 200),
            currency: $invoice->currency,
            description: __('cases.draft.invoice_description', [
                'number' => $invoice->number,
                'billed' => $invoice->money()->format(),
                'categories' => implode(', ', array_map(fn ($c) => $c->category->label(), $overbilled)) ?: '—',
            ]),
            counterparty: $invoice->counterparty,
            amountDetected: $amount?->toStorage(),
            amountClaimed: $amount?->toStorage(),
            direction: ClaimDirection::Receivable,
        ), [$invoice], 'invoice');
    }

    /**
     * @return array{0: string|null, 1: string}
     */
    private function valuation(Operation $operation, ?Quantity $quantity): array
    {
        $notes = [];
        $price = $quantity !== null ? $this->prices->resolve($operation, $quantity->dimension, $notes) : null;

        return $price !== null
            ? [$price->valueOf($quantity)->toStorage(), $price->price->currency]
            : [null, $this->tenant->requireCompany()->reporting_currency];
    }

    /**
     * @param  list<Model>  $models
     * @return list<Model>
     */
    private function unique(array $models): array
    {
        $seen = [];

        return array_values(array_filter($models, function (Model $m) use (&$seen): bool {
            $key = $m->getMorphClass().':'.$m->getKey();
            if (isset($seen[$key])) {
                return false;
            }
            $seen[$key] = true;

            return true;
        }));
    }
}
