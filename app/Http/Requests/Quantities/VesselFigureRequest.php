<?php

declare(strict_types=1);

namespace App\Http\Requests\Quantities;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Models\Counterparty;
use App\Models\Document;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class VesselFigureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('recordVesselFigure', [MeasurementEvent::class, $this->operation()]);
    }

    public function operation(): Operation
    {
        $measurement = $this->route('measurement');
        if ($measurement instanceof MeasurementEvent) {
            return $measurement->loadMissing('operation')->operation;
        }

        /** @var Operation */
        return $this->route('operation');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $dimensions = $this->operation()->loadMissing('commodity')->commodity->measuredDimensions();

        return [
            'kind' => ['required', Rule::enum(VesselFigureKind::class)],
            // Whose figure it is; required by the action once the operation carries several vessels.
            'vessel' => ['nullable', 'ulid', $this->onOperation()],
            'quantity' => ['required', 'decimal:0,6', 'gt:0', 'max:99999999999'],
            'unit' => ['required', Rule::in(array_map(fn (UnitOfMeasure $u) => $u->value, array_merge(...array_map(fn ($d) => UnitOfMeasure::forDimension($d), $dimensions))))],
            'damaged' => ['nullable', 'integer', 'min:0'],
            'measured_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'confidence' => ['required', Rule::in(array_map(fn (DataConfidence $c) => $c->value, VesselFigureKind::allowedConfidence()))],
            'moisture_pct' => ['nullable', 'decimal:0,4', 'min:0', 'lt:100'],
            'surveyor' => ['nullable', 'ulid', $this->visible(Counterparty::class, 'surveyor')],
            'source_document' => ['nullable', 'ulid', $this->visible(Document::class, 'source_document')],
            'reference' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'reason' => [$this->route('measurement') instanceof MeasurementEvent ? 'required' : 'nullable', 'string', 'min:5', 'max:2000'],
        ];
    }

    /**
     * Only a vessel of this operation may own one of its figures.
     */
    private function onOperation(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && ! $this->operation()->operationVessels()->where('ulid', $value)->exists()) {
                $fail(__('validation.exists', ['attribute' => __('quantities.fields.vessel')]));
            }
        };
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function visible(string $model, string $field): Closure
    {
        // Unknown or foreign references fail loudly instead of being dropped.
        return function (string $attribute, mixed $value, Closure $fail) use ($model, $field): void {
            if (is_string($value) && ! $model::query()->where('ulid', $value)->exists()) {
                $fail(__('validation.exists', ['attribute' => __('quantities.fields.'.$field)]));
            }
        };
    }

    public function toData(): VesselFigureData
    {
        $kind = VesselFigureKind::from((string) $this->input('kind'));
        $zone = $this->operation()->portFor($kind->side())->zone();
        $local = CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('measured_at'), $zone);

        return new VesselFigureData(
            kind: $kind,
            quantity: (string) $this->input('quantity'),
            unit: UnitOfMeasure::from((string) $this->input('unit')),
            measuredAt: ($local ?: CarbonImmutable::now($zone))->utc(),
            confidence: DataConfidence::from((string) $this->input('confidence')),
            moisturePct: $this->filled('moisture_pct') ? (string) $this->input('moisture_pct') : null,
            operationVessel: $this->filled('vessel') ? $this->operation()->operationVessels()->where('ulid', (string) $this->input('vessel'))->first() : null,
            surveyor: $this->filled('surveyor') ? Counterparty::query()->where('ulid', (string) $this->input('surveyor'))->first() : null,
            sourceDocument: $this->filled('source_document') ? Document::query()->where('ulid', (string) $this->input('source_document'))->first() : null,
            reference: $this->filled('reference') ? trim((string) $this->input('reference')) : null,
            notes: $this->filled('notes') ? trim((string) $this->input('notes')) : null,
            damaged: $this->filled('damaged') ? (string) $this->input('damaged') : null,
        );
    }
}
