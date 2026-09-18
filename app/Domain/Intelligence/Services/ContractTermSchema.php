<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Services;

use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Intelligence\Contracts\ProposalSchema;
use App\Domain\Intelligence\Exceptions\InvalidProposal;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Models\Contract;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The closed list of contract terms a model may propose, with the type each one has to be. A model can never
 * reach a column that is not here: anything else it returns is dropped before a person ever sees it.
 */
final readonly class ContractTermSchema implements ProposalSchema
{
    /**
     * path => [type, how to describe it to the model]
     *
     * @return array<string, array{type: string, hint: string}>
     */
    public function definitions(): array
    {
        return [
            'contract_date' => ['type' => 'date', 'hint' => 'date the contract or charter party was signed, YYYY-MM-DD'],
            'incoterm' => ['type' => 'enum:incoterm', 'hint' => 'delivery term, one of: '.implode(', ', array_map(fn (Incoterm $c) => $c->value, Incoterm::cases()))],
            'laycan_start' => ['type' => 'date', 'hint' => 'first day of the laycan, YYYY-MM-DD'],
            'laycan_end' => ['type' => 'date', 'hint' => 'last day of the laycan, YYYY-MM-DD'],
            'quantity' => ['type' => 'decimal', 'hint' => 'contracted cargo quantity, digits only'],
            'quantity_unit' => ['type' => 'unit', 'hint' => 'unit of that quantity, e.g. t for metric tonnes'],
            'quantity_tolerance_pct' => ['type' => 'decimal', 'hint' => 'more-or-less option in percent, e.g. 10 for 10 % MOLOO'],
            'price_basis' => ['type' => 'enum:price_basis', 'hint' => 'fixed or formula'],
            'unit_price' => ['type' => 'decimal', 'hint' => 'fixed price per unit, digits only'],
            'price_currency' => ['type' => 'currency', 'hint' => 'three letter currency of the price'],
            'price_unit' => ['type' => 'unit', 'hint' => 'unit the price is per, e.g. t'],
            'price_formula' => ['type' => 'string', 'hint' => 'price formula as written, if the price is index linked'],
            'discharge_rate' => ['type' => 'decimal', 'hint' => 'agreed discharge rate per day, digits only'],
            'discharge_rate_unit' => ['type' => 'unit', 'hint' => 'unit of the discharge rate, e.g. t'],
            'laytime_basis' => ['type' => 'enum:laytime_basis', 'hint' => 'how laytime counts, one of: '.implode(', ', array_map(fn (LaytimeBasis $c) => $c->value, LaytimeBasis::cases()))],
            'notice_time_hours' => ['type' => 'int', 'hint' => 'notice time (turn time) in hours after a valid NOR'],
            'laytime_allowed_hours' => ['type' => 'decimal', 'hint' => 'total laytime allowed in hours'],
            'demurrage_rate_per_day' => ['type' => 'decimal', 'hint' => 'demurrage per day, digits only'],
            'despatch_rate_per_day' => ['type' => 'decimal', 'hint' => 'despatch per day, digits only'],
            'demurrage_currency' => ['type' => 'currency', 'hint' => 'three letter currency of demurrage and despatch'],
            'claim_time_bar_days' => ['type' => 'int', 'hint' => 'days after completion within which a claim must be presented'],
        ];
    }

    public function has(string $path): bool
    {
        return array_key_exists($path, $this->definitions());
    }

    public function label(string $path): string
    {
        return __('ai.terms.'.$path);
    }

    /**
     * What the contract says today, formatted the way a proposal is.
     */
    public function current(Contract $contract, string $path): ?string
    {
        $value = match ($path) {
            'contract_date' => $contract->contract_date?->toDateString(),
            'incoterm' => $contract->incoterm?->value,
            'laycan_start' => $contract->laycan_start?->toDateString(),
            'laycan_end' => $contract->laycan_end?->toDateString(),
            'quantity' => $contract->quantity_original,
            'quantity_unit' => $contract->quantity_unit,
            'quantity_tolerance_pct' => $contract->quantity_tolerance_pct,
            'price_basis' => $contract->price_basis?->value,
            'unit_price' => $contract->unit_price,
            'price_currency' => $contract->price_currency,
            'price_unit' => $contract->price_unit,
            'price_formula' => $contract->price_formula,
            'discharge_rate' => $contract->discharge_rate_base,
            'discharge_rate_unit' => $contract->discharge_rate_unit,
            'laytime_basis' => $contract->laytime_basis?->value,
            'notice_time_hours' => $contract->notice_time_hours !== null ? (string) $contract->notice_time_hours : null,
            'laytime_allowed_hours' => $contract->laytime_allowed_hours,
            'demurrage_rate_per_day' => $contract->demurrage_rate_per_day,
            'despatch_rate_per_day' => $contract->despatch_rate_per_day,
            'demurrage_currency' => $contract->demurrage_currency,
            'claim_time_bar_days' => $contract->claim_time_bar_days !== null ? (string) $contract->claim_time_bar_days : null,
            default => null,
        };

        return $value === null || $value === '' ? null : $this->normalise($path, $value);
    }

    /**
     * A value is only allowed through if it really is of the declared type — a model's confident prose is
     * not a reason to write "about 48 hours" into a laytime column.
     *
     * @throws InvalidProposal
     */
    public function normalise(string $path, string $value): string
    {
        $definitions = $this->definitions();
        if (! isset($definitions[$path])) {
            throw new InvalidProposal($path, 'ai.errors.unknown_field');
        }
        $value = trim($value);
        if ($value === '') {
            throw new InvalidProposal($path, 'ai.errors.empty_value');
        }

        try {
            return match ($definitions[$path]['type']) {
                'date' => $this->date($path, $value),
                'int' => (string) $this->positiveInt($value),
                'decimal' => BigDecimal::of(str_replace([' ', ','], '', $value))->toString(),
                'currency' => $this->currency($value),
                'unit' => (UnitOfMeasure::tryFrom($value) ?? throw new InvalidProposal($path, 'ai.errors.bad_unit'))->value,
                'enum:incoterm' => (Incoterm::tryFrom(mb_strtoupper($value)) ?? throw new InvalidProposal($path, 'ai.errors.bad_value'))->value,
                'enum:price_basis' => (PriceBasis::tryFrom(mb_strtolower($value)) ?? throw new InvalidProposal($path, 'ai.errors.bad_value'))->value,
                'enum:laytime_basis' => (LaytimeBasis::tryFrom(mb_strtolower($value)) ?? throw new InvalidProposal($path, 'ai.errors.bad_value'))->value,
                default => mb_substr($value, 0, 255),
            };
        } catch (InvalidProposal $e) {
            throw $e;
        } catch (Throwable) {
            throw new InvalidProposal($path, 'ai.errors.bad_value');
        }
    }

    /**
     * The contract as it would be with these confirmed values applied — nothing else is touched.
     *
     * @param  array<string, string>  $values  path => confirmed value
     */
    public function apply(Contract $contract, array $values): ContractData
    {
        $contract->loadMissing(['counterparty', 'commodity', 'loadPort', 'dischargePort']);
        $get = fn (string $path) => $values[$path] ?? $this->current($contract, $path);
        $date = fn (string $path) => ($raw = $get($path)) !== null ? CarbonImmutable::parse($raw, 'UTC') : null;
        $unit = fn (string $path) => ($raw = $get($path)) !== null ? UnitOfMeasure::tryFrom($raw) : null;
        $int = fn (string $path) => ($raw = $get($path)) !== null ? (int) $raw : null;

        return new ContractData(
            type: $contract->contract_type,
            reference: $contract->reference,
            status: $contract->status,
            counterparty: $contract->counterparty,
            commodity: $contract->commodity,
            contractDate: $date('contract_date'),
            incoterm: ($raw = $get('incoterm')) !== null ? Incoterm::tryFrom($raw) : null,
            loadPort: $contract->loadPort,
            dischargePort: $contract->dischargePort,
            laycanStart: $date('laycan_start'),
            laycanEnd: $date('laycan_end'),
            quantity: $get('quantity'),
            quantityUnit: $unit('quantity_unit'),
            quantityTolerancePct: $get('quantity_tolerance_pct'),
            priceBasis: ($raw = $get('price_basis')) !== null ? PriceBasis::tryFrom($raw) : null,
            unitPrice: $get('unit_price'),
            priceCurrency: $get('price_currency'),
            priceUnit: $unit('price_unit'),
            priceFormula: $get('price_formula'),
            dischargeRate: $get('discharge_rate'),
            dischargeRateUnit: $unit('discharge_rate_unit'),
            laytimeBasis: ($raw = $get('laytime_basis')) !== null ? LaytimeBasis::tryFrom($raw) : null,
            noticeTimeHours: $int('notice_time_hours'),
            laytimeAllowedHours: $get('laytime_allowed_hours'),
            demurrageRatePerDay: $get('demurrage_rate_per_day'),
            despatchRatePerDay: $get('despatch_rate_per_day'),
            demurrageCurrency: $get('demurrage_currency'),
            claimTimeBarDays: $int('claim_time_bar_days'),
            notes: $contract->notes,
        );
    }

    private function date(string $path, string $value): string
    {
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC');

        return $date instanceof CarbonImmutable ? $date->toDateString() : throw new InvalidProposal($path, 'ai.errors.bad_date');
    }

    private function positiveInt(string $value): int
    {
        if (! preg_match('/^\d{1,6}$/', $value)) {
            throw new InvalidProposal('', 'ai.errors.bad_value');
        }

        return (int) $value;
    }

    private function currency(string $value): string
    {
        $value = mb_strtoupper($value);
        if (! preg_match('/^[A-Z]{3}$/', $value)) {
            throw new InvalidProposal('', 'ai.errors.bad_currency');
        }

        return $value;
    }
}
