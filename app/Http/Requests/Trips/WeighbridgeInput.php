<?php

declare(strict_types=1);

namespace App\Http\Requests\Trips;

use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Reconciliation\Enums\DataConfidence;
use Carbon\CarbonImmutable;
use DateTimeZone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared validation and parsing of weighbridge fields for trip requests.
 *
 * @phpstan-require-extends FormRequest
 */
trait WeighbridgeInput
{
    /**
     * @return array<string, mixed>
     */
    protected function weighbridgeRules(): array
    {
        return [
            'gross' => ['nullable', 'decimal:0,3', 'gt:0', 'max:999999'],
            'tare' => ['nullable', 'decimal:0,3', 'gt:0', 'max:999999'],
            'net' => ['nullable', 'decimal:0,3', 'gt:0', 'max:999999'],
            'unit' => ['required', Rule::in(array_map(fn (UnitOfMeasure $u) => $u->value, UnitOfMeasure::forDimension(Dimension::Mass)))],
            'measured_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ticket_number' => ['nullable', 'string', 'max:60'],
            'confidence' => ['nullable', Rule::in([DataConfidence::Confirmed->value, DataConfidence::Estimated->value, DataConfidence::Disputed->value])],
            'latitude' => ['nullable', 'decimal:0,6', 'between:-90,90'],
            'longitude' => ['nullable', 'decimal:0,6', 'between:-180,180'],
            'client_uuid' => ['nullable', 'uuid'],
            'photo' => ['nullable', 'file', 'max:25600'],
        ];
    }

    protected function reading(): WeighbridgeReading
    {
        $value = fn (string $key): ?string => $this->filled($key) ? (string) $this->input($key) : null;

        return WeighbridgeReading::from($value('gross'), $value('tare'), $value('net'), UnitOfMeasure::from((string) $this->input('unit')));
    }

    protected function measuredAt(DateTimeZone $zone): CarbonImmutable
    {
        $local = CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('measured_at'), $zone);

        return ($local ?: CarbonImmutable::now($zone))->utc();
    }

    protected function confidence(): DataConfidence
    {
        return DataConfidence::tryFrom((string) $this->input('confidence')) ?? DataConfidence::Confirmed;
    }
}
