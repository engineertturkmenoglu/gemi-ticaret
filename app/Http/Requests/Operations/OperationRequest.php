<?php

declare(strict_types=1);

namespace App\Http\Requests\Operations;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\DTOs\OperationData;
use App\Models\Commodity;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\Port;
use App\Models\Vessel;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Every referenced record is looked up through its tenant-aware model scope, so ULIDs of other
 * companies' vessels, ports, commodities or counterparties fail validation like unknown ones.
 */
final class OperationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $operation = $this->route('operation');

        return $operation instanceof Operation
            ? (bool) $this->user()?->can('update', $operation)
            : (bool) $this->user()?->can('create', Operation::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:150'],
            'commodity' => ['required', 'ulid', $this->visible(Commodity::class)],
            'vessel' => ['nullable', 'ulid', $this->visible(Vessel::class)],
            'load_port' => ['required', 'ulid', $this->visible(Port::class)],
            'discharge_port' => ['required', 'ulid', $this->visible(Port::class)],
            'supplier' => ['nullable', 'ulid', $this->visible(Counterparty::class)],
            'buyer' => ['nullable', 'ulid', $this->visible(Counterparty::class)],
            'agent' => ['nullable', 'ulid', $this->visible(Counterparty::class)],
            'bl_quantity' => ['nullable', 'decimal:0,6', 'gt:0', 'max:99999999999'],
            'bl_quantity_unit' => ['required_with:bl_quantity', 'nullable', Rule::enum(UnitOfMeasure::class)],
            'bl_date' => ['nullable', 'date_format:Y-m-d'],
            'laycan_start' => ['nullable', 'date_format:Y-m-d'],
            'laycan_end' => ['nullable', 'date_format:Y-m-d'],
            // Local time at the discharge port (HTML datetime-local).
            'eta_discharge' => ['nullable', 'date_format:Y-m-d\TH:i'],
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
                $fail(__('validation.exists', ['attribute' => __('operations.fields.'.$attribute)]));
            }
        };
    }

    public function toData(): OperationData
    {
        /** @var Port $dischargePort */
        $dischargePort = Port::query()->where('ulid', (string) $this->input('discharge_port'))->firstOrFail();
        $find = fn (string $model, string $key): ?Model => $this->filled($key) ? $model::query()->where('ulid', (string) $this->input($key))->firstOrFail() : null;
        $date = fn (string $key): ?CarbonImmutable => $this->filled($key) ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input($key), 'UTC') ?: null : null;

        $eta = null;
        if ($this->filled('eta_discharge')) {
            $local = CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('eta_discharge'), $dischargePort->zone());
            $eta = $local instanceof CarbonImmutable ? $local->utc() : null;
        }

        /** @var Commodity $commodity */
        $commodity = $find(Commodity::class, 'commodity');
        /** @var Port $loadPort */
        $loadPort = $find(Port::class, 'load_port');
        /** @var Vessel|null $vessel */
        $vessel = $find(Vessel::class, 'vessel');
        /** @var Counterparty|null $supplier */
        $supplier = $find(Counterparty::class, 'supplier');
        /** @var Counterparty|null $buyer */
        $buyer = $find(Counterparty::class, 'buyer');
        /** @var Counterparty|null $agent */
        $agent = $find(Counterparty::class, 'agent');

        return new OperationData(
            commodity: $commodity,
            loadPort: $loadPort,
            dischargePort: $dischargePort,
            vessel: $vessel,
            supplier: $supplier,
            buyer: $buyer,
            agent: $agent,
            blQuantityValue: $this->filled('bl_quantity') ? (string) $this->input('bl_quantity') : null,
            blQuantityUnit: $this->filled('bl_quantity') ? UnitOfMeasure::tryFrom((string) $this->input('bl_quantity_unit')) : null,
            blDate: $date('bl_date'),
            laycanStart: $date('laycan_start'),
            laycanEnd: $date('laycan_end'),
            etaDischarge: $eta,
            title: $this->filled('title') ? $this->string('title')->squish()->toString() : null,
            notes: $this->filled('notes') ? trim((string) $this->input('notes')) : null,
        );
    }
}
