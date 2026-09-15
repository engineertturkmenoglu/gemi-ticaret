<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Vessel\DTOs\VesselData;
use App\Domain\Vessel\Enums\VesselType;
use App\Domain\Vessel\ValueObjects\ImoNumber;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\Intl\Countries;

final class VesselRequest extends FormRequest
{
    public function authorize(): bool
    {
        $vessel = $this->route('vessel');

        return $vessel instanceof Vessel
            ? (bool) $this->user()?->can('update', $vessel)
            : (bool) $this->user()?->can('create', Vessel::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('imo_number')) {
            $this->merge(['imo_number' => preg_replace('/^IMO\s*/i', '', trim((string) $this->input('imo_number')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $vessel = $this->route('vessel');
        $massUnits = array_map(static fn (UnitOfMeasure $u): string => $u->value, UnitOfMeasure::forDimension(Dimension::Mass));

        return [
            'name' => ['required', 'string', 'max:150'],
            'vessel_type' => ['required', Rule::enum(VesselType::class)],
            'imo_number' => ['nullable', 'string', function (string $attribute, mixed $value, Closure $fail) use ($vessel): void {
                if (! is_string($value) || ! ImoNumber::isValid($value)) {
                    $fail(__('vessels.errors.invalid_imo'));

                    return;
                }
                $taken = Vessel::query()->where('imo_number', $value)
                    ->when($vessel instanceof Vessel ? $vessel->id : null, fn ($q, int $id) => $q->whereKeyNot($id))
                    ->exists();
                if ($taken) {
                    $fail(__('vessels.errors.imo_exists'));
                }
            }],
            'flag_country_code' => ['nullable', 'string', Rule::in(Countries::getCountryCodes())],
            'mmsi' => ['nullable', 'string', 'regex:/^\d{9}$/'],
            'call_sign' => ['nullable', 'string', 'max:20'],
            'year_built' => ['nullable', 'integer', 'between:1900,'.((int) date('Y') + 3)],
            // Entered in any mass unit (defaults to the company unit), stored in kilograms.
            'deadweight' => ['nullable', 'decimal:0,3', 'gt:0', 'max:999999999'],
            'deadweight_unit' => ['required_with:deadweight', 'nullable', Rule::in($massUnits)],
            'gross_tonnage' => ['nullable', 'integer', 'min:1', 'max:4294967295'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function toData(TenantContext $tenant): VesselData
    {
        $unit = UnitOfMeasure::tryFrom((string) $this->input('deadweight_unit')) ?? $tenant->requireCompany()->mass_unit;

        return new VesselData(
            name: $this->string('name')->squish()->toString(),
            type: VesselType::from((string) $this->input('vessel_type')),
            imo: $this->filled('imo_number') ? ImoNumber::fromString((string) $this->input('imo_number')) : null,
            flagCountryCode: $this->filled('flag_country_code') ? (string) $this->input('flag_country_code') : null,
            mmsi: $this->filled('mmsi') ? (string) $this->input('mmsi') : null,
            callSign: $this->filled('call_sign') ? strtoupper(trim((string) $this->input('call_sign'))) : null,
            yearBuilt: $this->filled('year_built') ? $this->integer('year_built') : null,
            deadweight: $this->filled('deadweight') ? Quantity::of((string) $this->input('deadweight'), $unit) : null,
            grossTonnage: $this->filled('gross_tonnage') ? $this->integer('gross_tonnage') : null,
            notes: $this->filled('notes') ? trim((string) $this->input('notes')) : null,
        );
    }
}
