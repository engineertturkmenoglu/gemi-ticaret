<?php

declare(strict_types=1);

namespace App\Domain\Contract\Actions;

use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Contract\Exceptions\InvalidContractTerms;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Models\Contract;
use Brick\Math\BigDecimal;

/**
 * Structured terms with their commercial invariants. The signed original is attached separately
 * as a document; changes to terms are audited field by field.
 */
final class SaveContract
{
    public function __invoke(ContractData $data, ?Contract $contract = null): Contract
    {
        $this->assertValid($data);

        $quantityUnit = $data->quantity !== null ? $data->quantityUnit : null;
        $quantity = $data->quantity !== null && $quantityUnit !== null ? Quantity::of($data->quantity, $quantityUnit) : null;
        $rateUnit = $data->dischargeRate !== null ? $data->dischargeRateUnit : null;
        $dischargeRate = $data->dischargeRate !== null && $rateUnit !== null ? Quantity::of($data->dischargeRate, $rateUnit) : null;

        $contract ??= new Contract;
        $contract->fill([
            'contract_type' => $data->type,
            'reference' => $data->reference,
            'status' => $data->status,
            'counterparty_id' => $data->counterparty->id,
            'commodity_id' => $data->commodity?->id,
            'contract_date' => $data->contractDate,
            'incoterm' => $data->incoterm,
            // Only a sale says who trucks the cargo inland.
            'inland_logistics' => $data->type === ContractType::Sales ? $data->inlandLogistics : null,
            // The Incoterm's qualifier belongs to a sale or purchase, the loading/discharge term to a charter.
            'incoterm_variant' => in_array($data->type, [ContractType::Sales, ContractType::Purchase], true) ? $data->incotermVariant : null,
            'cargo_handling' => $data->type->isCharter() ? $data->cargoHandling : null,
            'load_port_id' => $data->loadPort?->id,
            'discharge_port_id' => $data->dischargePort?->id,
            'laycan_start' => $data->laycanStart,
            'laycan_end' => $data->laycanEnd,
            'quantity_base' => $quantity?->toStorage(),
            'quantity_original' => $quantity !== null ? $data->quantity : null,
            'quantity_unit' => $quantity !== null ? $quantityUnit->value : null,
            'quantity_tolerance_pct' => $data->quantityTolerancePct,
            'price_basis' => $data->priceBasis,
            'unit_price' => $data->unitPrice !== null && $data->priceCurrency !== null ? Money::of($data->unitPrice, $data->priceCurrency)->toStorage() : null,
            'price_currency' => $data->unitPrice !== null ? $data->priceCurrency : null,
            'price_unit' => $data->unitPrice !== null ? $data->priceUnit?->value : null,
            'price_formula' => $data->priceFormula,
            'discharge_rate_base' => $dischargeRate?->toStorage(),
            'discharge_rate_unit' => $dischargeRate !== null ? $rateUnit->value : null,
            'laytime_basis' => $data->laytimeBasis,
            'notice_time_hours' => $data->noticeTimeHours,
            'laytime_allowed_hours' => $data->laytimeAllowedHours,
            'demurrage_rate_per_day' => $data->demurrageRatePerDay !== null && $data->demurrageCurrency !== null ? Money::of($data->demurrageRatePerDay, $data->demurrageCurrency)->toStorage() : null,
            'despatch_rate_per_day' => $data->despatchRatePerDay !== null && $data->demurrageCurrency !== null ? Money::of($data->despatchRatePerDay, $data->demurrageCurrency)->toStorage() : null,
            'demurrage_currency' => $data->demurrageRatePerDay !== null || $data->despatchRatePerDay !== null ? $data->demurrageCurrency : null,
            'claim_time_bar_days' => $data->claimTimeBarDays,
            'notes' => $data->notes,
        ])->save();

        return $contract;
    }

    public function assertValid(ContractData $data): void
    {
        $allowed = $data->type->counterpartyTypes();
        if (array_intersect(array_map(fn ($t) => $t->value, $allowed), array_map(fn ($t) => $t->value, $data->counterparty->loadMissing('typeAssignments')->types())) === []) {
            throw new InvalidContractTerms('counterparty', 'contracts.errors.counterparty_type', ['types' => implode(' / ', array_map(fn ($t) => $t->label(), $allowed))]);
        }

        if ($data->loadPort !== null && $data->dischargePort !== null && $data->loadPort->id === $data->dischargePort->id) {
            throw new InvalidContractTerms('discharge_port', 'operations.errors.same_ports');
        }

        if ($data->laycanStart !== null && $data->laycanEnd !== null && $data->laycanEnd->lessThan($data->laycanStart)) {
            throw new InvalidContractTerms('laycan_end', 'operations.errors.laycan_order');
        }

        $measure = $data->commodity?->primary_measure->dimension();
        foreach (['quantity_unit' => $data->quantityUnit, 'price_unit' => $data->priceUnit, 'discharge_rate_unit' => $data->dischargeRateUnit] as $field => $unit) {
            if ($unit !== null && $measure !== null && $unit->dimension() !== $measure) {
                throw new InvalidContractTerms($field, 'operations.errors.quantity_dimension');
            }
        }

        if ($data->quantityTolerancePct !== null && (BigDecimal::of($data->quantityTolerancePct)->isNegative() || BigDecimal::of($data->quantityTolerancePct)->isGreaterThan(100))) {
            throw new InvalidContractTerms('quantity_tolerance_pct', 'cargo.errors.percentage_range');
        }

        if ($data->priceBasis === PriceBasis::Fixed && ($data->unitPrice === null || $data->priceCurrency === null || $data->priceUnit === null)) {
            throw new InvalidContractTerms('unit_price', 'contracts.errors.fixed_price_incomplete');
        }
        if ($data->priceBasis === PriceBasis::Formula && ($data->priceFormula === null || trim($data->priceFormula) === '')) {
            throw new InvalidContractTerms('price_formula', 'contracts.errors.formula_required');
        }

        $hasDemurrageTerms = $data->demurrageRatePerDay !== null || $data->despatchRatePerDay !== null;
        if ($hasDemurrageTerms && $data->demurrageCurrency === null) {
            throw new InvalidContractTerms('demurrage_currency', 'contracts.errors.demurrage_currency_required');
        }
        // Without a time bar a demurrage claim can silently expire (SPEC §4, Phase 5).
        if ($data->demurrageRatePerDay !== null && $data->claimTimeBarDays === null) {
            throw new InvalidContractTerms('claim_time_bar_days', 'contracts.errors.time_bar_required');
        }
    }
}
