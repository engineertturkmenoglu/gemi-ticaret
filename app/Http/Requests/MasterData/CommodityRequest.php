<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Domain\Cargo\DTOs\CommodityData;
use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Models\Commodity;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CommodityRequest extends FormRequest
{
    public function authorize(): bool
    {
        $commodity = $this->route('commodity');

        return $commodity instanceof Commodity
            ? (bool) $this->user()?->can('update', $commodity)
            : (bool) $this->user()?->can('create', Commodity::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $commodity = $this->route('commodity');

        return [
            'name' => ['required', 'string', 'max:150', function (string $attribute, mixed $value, Closure $fail) use ($commodity): void {
                $taken = Commodity::query()->where('name', is_string($value) ? trim($value) : '')
                    ->when($commodity instanceof Commodity ? $commodity->id : null, fn ($q, int $id) => $q->whereKeyNot($id))
                    ->exists();
                if ($taken) {
                    $fail(__('validation.unique', ['attribute' => __('cargo.fields.name')]));
                }
            }],
            'hs_code' => ['nullable', 'string', 'regex:/^\d{4}(\.?\d{2}){0,3}$/'],
            'cargo_type' => ['required', Rule::enum(CargoType::class)],
            'primary_measure' => ['required', Rule::enum(PrimaryMeasure::class)],
            'default_unit' => ['required', Rule::enum(UnitOfMeasure::class)],
            'secondary_measures' => ['nullable', 'array'],
            'secondary_measures.*' => ['string', 'distinct', Rule::enum(PrimaryMeasure::class)],
            'quality_tracked' => ['nullable', 'boolean'],
            'moisture_governed' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function toData(): CommodityData
    {
        return new CommodityData(
            name: $this->string('name')->squish()->toString(),
            cargoType: CargoType::from((string) $this->input('cargo_type')),
            primaryMeasure: PrimaryMeasure::from((string) $this->input('primary_measure')),
            defaultUnit: UnitOfMeasure::from((string) $this->input('default_unit')),
            secondaryMeasures: array_values(array_map(static fn (string $m): PrimaryMeasure => PrimaryMeasure::from($m), (array) $this->input('secondary_measures', []))),
            qualityTracked: $this->boolean('quality_tracked'),
            moistureGoverned: $this->boolean('moisture_governed'),
            hsCode: $this->filled('hs_code') ? (string) $this->input('hs_code') : null,
            notes: $this->filled('notes') ? trim((string) $this->input('notes')) : null,
        );
    }
}
