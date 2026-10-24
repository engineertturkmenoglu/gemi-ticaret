<?php

declare(strict_types=1);

namespace App\Http\Requests\Contracts;

use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\CargoHandling;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\IncotermVariant;
use App\Domain\Contract\Enums\InlandLogistics;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Models\Commodity;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Port;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        $contract = $this->route('contract');

        return $contract instanceof Contract
            ? (bool) $this->user()?->can('update', $contract)
            : (bool) $this->user()?->can('create', Contract::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $contract = $this->route('contract');
        $activeCurrency = Rule::exists('currencies', 'code')->where('is_active', true);

        return [
            'contract_type' => ['required', Rule::enum(ContractType::class)],
            'reference' => ['required', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail) use ($contract): void {
                $taken = Contract::query()->where('contract_type', (string) $this->input('contract_type'))->where('reference', is_string($value) ? trim($value) : '')
                    ->when($contract instanceof Contract ? $contract->id : null, fn ($q, int $id) => $q->whereKeyNot($id))->exists();
                if ($taken) {
                    $fail(__('validation.unique', ['attribute' => __('contracts.fields.reference')]));
                }
            }],
            'status' => ['required', Rule::enum(ContractStatus::class)],
            'counterparty' => ['required', 'ulid', $this->visible(Counterparty::class)],
            'commodity' => ['nullable', 'ulid', $this->visible(Commodity::class)],
            'contract_date' => ['nullable', 'date_format:Y-m-d'],
            'incoterm' => ['nullable', Rule::enum(Incoterm::class)],
            'inland_logistics' => ['nullable', Rule::enum(InlandLogistics::class)],
            'incoterm_variant' => ['nullable', Rule::enum(IncotermVariant::class)],
            'cargo_handling' => ['nullable', Rule::enum(CargoHandling::class)],
            'load_port' => ['nullable', 'ulid', $this->visible(Port::class)],
            'discharge_port' => ['nullable', 'ulid', $this->visible(Port::class)],
            'laycan_start' => ['nullable', 'date_format:Y-m-d'],
            'laycan_end' => ['nullable', 'date_format:Y-m-d'],
            'quantity' => ['nullable', 'decimal:0,6', 'gt:0'],
            'quantity_unit' => ['required_with:quantity', 'nullable', Rule::enum(UnitOfMeasure::class)],
            'quantity_tolerance_pct' => ['nullable', 'decimal:0,4', 'min:0', 'max:100'],
            'price_basis' => ['nullable', Rule::enum(PriceBasis::class)],
            'unit_price' => ['nullable', 'decimal:0,4', 'gte:0'],
            'price_currency' => ['required_with:unit_price', 'nullable', 'string', 'size:3', $activeCurrency],
            'price_unit' => ['required_with:unit_price', 'nullable', Rule::enum(UnitOfMeasure::class)],
            'price_formula' => ['nullable', 'string', 'max:2000'],
            'discharge_rate' => ['nullable', 'decimal:0,3', 'gt:0'],
            'discharge_rate_unit' => ['required_with:discharge_rate', 'nullable', Rule::enum(UnitOfMeasure::class)],
            'laytime_basis' => ['nullable', Rule::enum(LaytimeBasis::class)],
            'notice_time_hours' => ['nullable', 'integer', 'min:0', 'max:240'],
            'laytime_allowed_hours' => ['nullable', 'decimal:0,2', 'gt:0', 'max:9999'],
            'demurrage_rate_per_day' => ['nullable', 'decimal:0,4', 'gte:0'],
            'despatch_rate_per_day' => ['nullable', 'decimal:0,4', 'gte:0'],
            'demurrage_currency' => ['nullable', 'string', 'size:3', $activeCurrency],
            'claim_time_bar_days' => ['nullable', 'integer', 'min:1', 'max:730'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function visible(string $model): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($model): void {
            if (is_string($value) && ! $model::query()->where('ulid', $value)->exists()) {
                $fail(__('validation.exists', ['attribute' => __('contracts.fields.'.$attribute)]));
            }
        };
    }

    public function toData(): ContractData
    {
        $find = fn (string $model, string $key): ?Model => $this->filled($key) ? $model::query()->where('ulid', (string) $this->input($key))->firstOrFail() : null;
        $string = fn (string $key): ?string => $this->filled($key) ? trim((string) $this->input($key)) : null;
        $date = fn (string $key): ?CarbonImmutable => $this->filled($key) ? (CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input($key), 'UTC') ?: null) : null;
        $unit = fn (string $key): ?UnitOfMeasure => UnitOfMeasure::tryFrom((string) $this->input($key));
        $int = fn (string $key): ?int => $this->filled($key) ? $this->integer($key) : null;

        /** @var Counterparty $counterparty */
        $counterparty = $find(Counterparty::class, 'counterparty');
        /** @var Commodity|null $commodity */
        $commodity = $find(Commodity::class, 'commodity');
        /** @var Port|null $loadPort */
        $loadPort = $find(Port::class, 'load_port');
        /** @var Port|null $dischargePort */
        $dischargePort = $find(Port::class, 'discharge_port');

        return new ContractData(
            type: ContractType::from((string) $this->input('contract_type')),
            reference: $this->string('reference')->squish()->toString(),
            status: ContractStatus::from((string) $this->input('status')),
            counterparty: $counterparty,
            commodity: $commodity,
            contractDate: $date('contract_date'),
            incoterm: Incoterm::tryFrom((string) $this->input('incoterm')),
            loadPort: $loadPort,
            dischargePort: $dischargePort,
            laycanStart: $date('laycan_start'),
            laycanEnd: $date('laycan_end'),
            quantity: $string('quantity'),
            quantityUnit: $this->filled('quantity') ? $unit('quantity_unit') : null,
            quantityTolerancePct: $string('quantity_tolerance_pct'),
            priceBasis: PriceBasis::tryFrom((string) $this->input('price_basis')),
            unitPrice: $string('unit_price'),
            priceCurrency: $this->filled('price_currency') ? strtoupper((string) $this->input('price_currency')) : null,
            priceUnit: $this->filled('unit_price') ? $unit('price_unit') : null,
            priceFormula: $string('price_formula'),
            dischargeRate: $string('discharge_rate'),
            dischargeRateUnit: $this->filled('discharge_rate') ? $unit('discharge_rate_unit') : null,
            laytimeBasis: LaytimeBasis::tryFrom((string) $this->input('laytime_basis')),
            noticeTimeHours: $int('notice_time_hours'),
            laytimeAllowedHours: $this->filled('laytime_allowed_hours') ? (string) $this->input('laytime_allowed_hours') : null,
            demurrageRatePerDay: $string('demurrage_rate_per_day'),
            despatchRatePerDay: $string('despatch_rate_per_day'),
            demurrageCurrency: $this->filled('demurrage_currency') ? strtoupper((string) $this->input('demurrage_currency')) : null,
            claimTimeBarDays: $int('claim_time_bar_days'),
            notes: $string('notes'),
            inlandLogistics: InlandLogistics::tryFrom((string) $this->input('inland_logistics')),
            incotermVariant: IncotermVariant::tryFrom((string) $this->input('incoterm_variant')),
            cargoHandling: CargoHandling::tryFrom((string) $this->input('cargo_handling')),
        );
    }
}
