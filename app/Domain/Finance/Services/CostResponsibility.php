<?php

declare(strict_types=1);

namespace App\Domain\Finance\Services;

use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\IncotermVariant;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\ValueObjects\ResponsibilityLine;
use App\Domain\Operation\Enums\LogisticsModel;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Services\OperationLogistics;
use App\Models\Contract;
use App\Models\Cost;
use App\Models\Operation;
use Illuminate\Support\Collection;

/**
 * Who pays for what on an operation, read from its contracts the way a trading desk reads them: the purchase and sale
 * Incoterms (with their bulk qualifiers), the charter and its loading/discharge terms, and who trucks the cargo
 * inland. Each element is then held against the costs recorded on the operation — a cost that is ours but missing,
 * or one that is the other side's yet booked here, is pointed out. Deterministic; nothing is booked or removed.
 */
final readonly class CostResponsibility
{
    public function __construct(private OperationLogistics $logistics) {}

    /**
     * @return list<ResponsibilityLine>
     */
    public function for(Operation $operation): array
    {
        $contracts = $operation->loadMissing('contracts')->contracts
            ->filter(fn (Contract $contract): bool => $contract->status !== ContractStatus::Terminated);
        $purchase = $contracts->first(fn (Contract $c): bool => $c->contract_type === ContractType::Purchase);
        /** @var Collection<int, Contract> $sales */
        $sales = $contracts->filter(fn (Contract $c): bool => $c->contract_type === ContractType::Sales)->values();
        $charter = $contracts->first(fn (Contract $c): bool => $c->contract_type->isCharter());

        $recorded = Cost::query()->where('operation_id', $operation->id)->toBase()
            ->selectRaw('category, count(*) as total')->groupBy('category')->pluck('total', 'category');
        /** @var array<string, int> $counts */
        $counts = $recorded->map(fn ($total): int => (int) $total)->all();
        // Before the ship has arrived, a cost of ours that is not booked yet is simply not booked yet.
        $early = in_array($operation->status, [OperationStatus::Draft, OperationStatus::Planned, OperationStatus::Nominated], true);

        $lines = [
            $this->line('freight', $this->freight($purchase, $sales, $charter), [CostCategory::Freight], $counts, $early),
            $this->line('insurance', $this->insurance($purchase, $sales), [CostCategory::Insurance], $counts, $early),
            $this->line('loading', $this->loading($purchase, $charter), [CostCategory::Stevedoring], $counts, $early),
            $this->line('discharge', $this->discharge($sales, $charter), [CostCategory::Stevedoring], $counts, $early),
            $this->line('inland', $this->inland($operation), [CostCategory::InlandTransport], $counts, $early),
            $this->line('customs', $this->customs($sales), [CostCategory::Customs], $counts, $early),
        ];

        // Loading and discharge share one cost category: a stevedoring line is not "unexpected" on the side that is
        // the other party's while the other side is ours.
        return array_map(function (ResponsibilityLine $candidate) use ($lines): ResponsibilityLine {
            if ($candidate->status !== 'unexpected') {
                return $candidate;
            }
            foreach ($lines as $other) {
                if ($other !== $candidate && $other->payer === 'us' && array_intersect(array_map(fn (CostCategory $c) => $c->value, $other->categories), array_map(fn (CostCategory $c) => $c->value, $candidate->categories)) !== []) {
                    return new ResponsibilityLine($candidate->element, $candidate->payer, 'ok', $candidate->categories, $candidate->reasonKey, $candidate->because, $candidate->recorded);
                }
            }

            return $candidate;
        }, $lines);
    }

    /**
     * @param  array{0: string, 1: string, 2: array<string, string>, 3?: bool}  $decision
     * @param  list<CostCategory>  $categories
     * @param  array<string, int>  $counts  recorded cost lines per category
     */
    private function line(string $element, array $decision, array $categories, array $counts, bool $early): ResponsibilityLine
    {
        [$payer, $reasonKey, $because] = $decision;
        $advisable = $decision[3] ?? false;
        $found = array_sum(array_map(fn (CostCategory $c): int => $counts[$c->value] ?? 0, $categories));
        $status = match (true) {
            $payer === 'unknown' => 'unknown',
            $payer === 'us' && $found === 0 => $advisable ? 'advisable' : ($early ? 'pending' : 'missing'),
            $payer === 'counterparty' && $found > 0 => 'unexpected',
            default => 'ok',
        };

        return new ResponsibilityLine($element, $payer, $status, $categories, $reasonKey, $because, $found);
    }

    /**
     * @param  Collection<int, Contract>  $sales
     * @return array{0: string, 1: string, 2: array<string, string>}
     */
    private function freight(?Contract $purchase, Collection $sales, ?Contract $charter): array
    {
        if ($charter !== null) {
            return ['us', 'charter', ['contract' => $charter->reference]];
        }
        if ($purchase?->incoterm?->sellerPaysMainCarriage() === true) {
            return ['counterparty', 'purchase_carriage', ['term' => $this->term($purchase)]];
        }
        $known = $sales->filter(fn (Contract $c): bool => $c->incoterm !== null);
        if ($known->isNotEmpty() && $known->every(fn (Contract $c): bool => $c->incoterm?->buyerArrangesCarriage() === true)) {
            return ['counterparty', 'sale_carriage', ['term' => $this->term($known->first())]];
        }
        $carried = $known->first(fn (Contract $c): bool => $c->incoterm?->sellerPaysMainCarriage() === true);
        if ($carried !== null && ($purchase === null || $purchase->incoterm?->buyerArrangesCarriage() === true || $purchase->incoterm?->buyerLoads() === true)) {
            return ['us', 'we_carry', ['purchase' => $purchase !== null ? $this->term($purchase) : '—', 'sale' => $this->term($carried)]];
        }

        return ['unknown', 'terms_missing', []];
    }

    /**
     * @param  Collection<int, Contract>  $sales
     * @return array{0: string, 1: string, 2: array<string, string>, 3?: bool}
     */
    private function insurance(?Contract $purchase, Collection $sales): array
    {
        if ($purchase?->incoterm?->sellerInsures() === true) {
            return ['counterparty', 'purchase_insured', ['term' => $this->term($purchase)]];
        }
        $insuring = $sales->first(fn (Contract $c): bool => $c->incoterm?->sellerInsures() === true);
        if ($insuring !== null) {
            return ['us', 'sale_requires_insurance', ['term' => $this->term($insuring)]];
        }
        $atRisk = $sales->first(fn (Contract $c): bool => $c->incoterm?->sellerBearsRiskToDestination() === true);
        if ($atRisk !== null) {
            return ['us', 'risk_to_destination', ['term' => $this->term($atRisk)], true];
        }
        if ($sales->contains(fn (Contract $c): bool => $c->incoterm !== null)) {
            return ['counterparty', 'buyer_insures', ['term' => $this->term($sales->first(fn (Contract $c): bool => $c->incoterm !== null))]];
        }

        return ['unknown', 'terms_missing', []];
    }

    /**
     * @return array{0: string, 1: string, 2: array<string, string>}
     */
    private function loading(?Contract $purchase, ?Contract $charter): array
    {
        if ($purchase?->incoterm === null) {
            return ['unknown', 'terms_missing', []];
        }
        if ($purchase->incoterm->buyerLoads()) {
            return ['us', 'we_load', ['term' => $this->term($purchase)]];
        }
        // From FOB on the supplier loads; plain FOB under a free-in charter still leaves stowing/trimming to us.
        if ($purchase->incoterm === Incoterm::FOB && $purchase->incoterm_variant !== IncotermVariant::StowedTrimmed && $charter?->cargo_handling?->chartererLoads() === true) {
            return ['us', 'we_trim', ['term' => $this->term($purchase), 'charter' => $charter->cargo_handling->code()]];
        }

        return ['counterparty', 'supplier_loads', ['term' => $this->term($purchase)]];
    }

    /**
     * @param  Collection<int, Contract>  $sales
     * @return array{0: string, 1: string, 2: array<string, string>}
     */
    private function discharge(Collection $sales, ?Contract $charter): array
    {
        $known = $sales->filter(fn (Contract $c): bool => $c->incoterm !== null);
        if ($known->isEmpty()) {
            return ['unknown', 'terms_missing', []];
        }
        // A sale delivered at destination makes the discharge ours, whatever the others say.
        $delivered = $known->first(fn (Contract $c): bool => $c->incoterm?->sellerBearsRiskToDestination() === true);
        if ($delivered !== null) {
            return ['us', 'we_deliver', ['term' => $this->term($delivered)]];
        }
        if ($known->every(fn (Contract $c): bool => $c->incoterm?->buyerArrangesCarriage() === true || $c->incoterm_variant === IncotermVariant::FreeOut)) {
            return ['counterparty', 'buyer_discharges', ['term' => $this->term($known->first())]];
        }
        if ($charter?->cargo_handling === null) {
            return ['unknown', 'charter_terms_missing', []];
        }

        return $charter->cargo_handling->chartererDischarges()
            ? ['us', 'charter_free_out', ['charter' => $charter->cargo_handling->code()]]
            : ['counterparty', 'owner_discharges', ['charter' => $charter->cargo_handling->code()]];
    }

    /**
     * @return array{0: string, 1: string, 2: array<string, string>}
     */
    private function inland(Operation $operation): array
    {
        $model = $this->logistics->for($operation);

        return $model === LogisticsModel::Buyer
            ? ['counterparty', 'buyer_trucks', ['model' => $model->label()]]
            : ['us', 'we_truck', ['model' => $model->label()]];
    }

    /**
     * @param  Collection<int, Contract>  $sales
     * @return array{0: string, 1: string, 2: array<string, string>}
     */
    private function customs(Collection $sales): array
    {
        $ddp = $sales->first(fn (Contract $c): bool => $c->incoterm?->sellerClearsImport() === true);
        if ($ddp !== null) {
            return ['us', 'we_clear', ['term' => $this->term($ddp)]];
        }
        $known = $sales->first(fn (Contract $c): bool => $c->incoterm !== null);

        return $known !== null ? ['counterparty', 'buyer_clears', ['term' => $this->term($known)]] : ['unknown', 'terms_missing', []];
    }

    private function term(?Contract $contract): string
    {
        if ($contract?->incoterm === null) {
            return '—';
        }

        return $contract->incoterm->value.($contract->incoterm_variant !== null ? ' '.$contract->incoterm_variant->label() : '').' · '.$contract->reference;
    }
}
