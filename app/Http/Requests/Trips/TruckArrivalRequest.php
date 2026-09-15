<?php

declare(strict_types=1);

namespace App\Http\Requests\Trips;

use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Models\TransportLeg;
use Illuminate\Foundation\Http\FormRequest;

final class TruckArrivalRequest extends FormRequest
{
    use WeighbridgeInput;

    public function authorize(): bool
    {
        $leg = $this->route('leg');

        return $leg instanceof TransportLeg && (bool) $this->user()?->can('captureArrival', $leg);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return $this->weighbridgeRules();
    }

    public function toData(TransportLeg $leg): TruckArrivalData
    {
        return new TruckArrivalData(
            reading: $this->reading(),
            measuredAt: $this->measuredAt($leg->loadMissing('operation.dischargePort')->operation->dischargePort->zone()),
            confidence: $this->confidence(),
            ticketNumber: $this->filled('ticket_number') ? trim((string) $this->input('ticket_number')) : null,
            latitude: $this->filled('latitude') ? (string) $this->input('latitude') : null,
            longitude: $this->filled('longitude') ? (string) $this->input('longitude') : null,
            clientUuid: $this->filled('client_uuid') ? (string) $this->input('client_uuid') : null,
        );
    }
}
