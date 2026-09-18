<?php

declare(strict_types=1);

namespace App\Http\Requests\Trips;

use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Models\Counterparty;
use App\Models\Driver;
use App\Models\Operation;
use App\Models\TransportLeg;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;

class TruckLoadRequest extends FormRequest
{
    use WeighbridgeInput;

    public function authorize(): bool
    {
        $operation = $this->route('operation');

        return $operation instanceof Operation && (bool) $this->user()?->can('capture', [TransportLeg::class, $operation]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...$this->weighbridgeRules(),
            'vehicle' => ['required', 'string', 'max:40'],
            // The vessel the truck was loaded from, as a parcel of this operation.
            'vessel' => ['nullable', 'ulid', $this->onOperation()],
            'trailer' => ['nullable', 'string', 'max:40'],
            'carrier' => ['nullable', 'ulid', $this->visible(Counterparty::class)],
            'driver' => ['nullable', 'ulid', $this->visible(Driver::class)],
            'waybill_number' => ['nullable', 'string', 'max:60'],
            'destination' => ['nullable', 'string', 'max:150'],
            'seals' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * The vessel must be one of this operation's: a parcel of another operation, or of another
     * company, fails validation like an unknown one.
     */
    private function onOperation(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $operation = $this->route('operation');
            if (is_string($value) && (! $operation instanceof Operation || ! $operation->operationVessels()->where('ulid', $value)->exists())) {
                $fail(__('validation.exists', ['attribute' => __('trips.fields.vessel')]));
            }
        };
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function visible(string $model): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($model): void {
            if (is_string($value) && ! $model::query()->where('ulid', $value)->exists()) {
                $fail(__('validation.exists', ['attribute' => __('trips.fields.'.$attribute)]));
            }
        };
    }

    public function toData(Operation $operation): TruckLoadData
    {
        /** @var Counterparty|null $carrier */
        $carrier = $this->filled('carrier') ? Counterparty::query()->where('ulid', (string) $this->input('carrier'))->firstOrFail() : null;
        /** @var Driver|null $driver */
        $driver = $this->filled('driver') ? Driver::query()->where('ulid', (string) $this->input('driver'))->firstOrFail() : null;

        return new TruckLoadData(
            vehicle: (string) $this->input('vehicle'),
            reading: $this->reading(),
            measuredAt: $this->measuredAt($operation->dischargePort->zone()),
            confidence: $this->confidence(),
            trailer: $this->filled('trailer') ? (string) $this->input('trailer') : null,
            carrier: $carrier,
            operationVessel: $this->filled('vessel') ? $operation->operationVessels()->where('ulid', (string) $this->input('vessel'))->first() : null,
            driver: $driver,
            ticketNumber: $this->filled('ticket_number') ? trim((string) $this->input('ticket_number')) : null,
            waybillNumber: $this->filled('waybill_number') ? trim((string) $this->input('waybill_number')) : null,
            destination: $this->filled('destination') ? trim((string) $this->input('destination')) : null,
            sealNumbers: $this->filled('seals') ? preg_split('/[\s,;]+/', (string) $this->input('seals')) ?: [] : [],
            clientUuid: $this->filled('client_uuid') ? (string) $this->input('client_uuid') : null,
            latitude: $this->filled('latitude') ? (string) $this->input('latitude') : null,
            longitude: $this->filled('longitude') ? (string) $this->input('longitude') : null,
        );
    }
}
