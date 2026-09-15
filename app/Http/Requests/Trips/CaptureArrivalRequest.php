<?php

declare(strict_types=1);

namespace App\Http\Requests\Trips;

use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Models\Operation;
use App\Models\TransportLeg;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Arrival from the offline app. The leg is identified by its server ULID, or — when the load was
 * captured offline and synced in the same batch — by the load's client UUID.
 */
final class CaptureArrivalRequest extends FormRequest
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
            'client_uuid' => ['required', 'uuid'],
            'leg' => ['required_without:leg_client_uuid', 'nullable', 'ulid'],
            'leg_client_uuid' => ['required_without:leg', 'nullable', 'uuid'],
        ];
    }

    public function leg(Operation $operation): ?TransportLeg
    {
        return $operation->transportLegs()
            ->when($this->filled('leg'), fn ($q) => $q->where('ulid', (string) $this->input('leg')), fn ($q) => $q->where('client_uuid', (string) $this->input('leg_client_uuid')))
            ->first();
    }

    public function toData(Operation $operation): TruckArrivalData
    {
        return new TruckArrivalData(
            reading: $this->reading(),
            measuredAt: $this->measuredAt($operation->loadMissing('dischargePort')->dischargePort->zone()),
            confidence: $this->confidence(),
            ticketNumber: $this->filled('ticket_number') ? trim((string) $this->input('ticket_number')) : null,
            latitude: $this->filled('latitude') ? (string) $this->input('latitude') : null,
            longitude: $this->filled('longitude') ? (string) $this->input('longitude') : null,
            clientUuid: (string) $this->input('client_uuid'),
        );
    }
}
