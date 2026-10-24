<?php

declare(strict_types=1);

namespace App\Http\Requests\Quantities;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\DTOs\DischargeReportData;
use App\Domain\Operation\Enums\DischargeReportSource;
use App\Models\Document;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DischargeReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('recordVesselFigure', [MeasurementEvent::class, $this->operation()]);
    }

    public function operation(): Operation
    {
        /** @var Operation */
        return $this->route('operation');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $dimension = $this->operation()->loadMissing('commodity')->commodity->primary_measure->dimension();

        return [
            'report_vessel' => ['nullable', 'ulid', $this->onOperation()],
            'report_cumulative' => ['required', 'decimal:0,6', 'gt:0', 'max:99999999999'],
            'report_unit' => ['required', Rule::in(array_map(fn (UnitOfMeasure $u) => $u->value, UnitOfMeasure::forDimension($dimension)))],
            'report_reported_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'report_source' => ['required', Rule::enum(DischargeReportSource::class)],
            'report_document' => ['nullable', 'ulid', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && ! Document::query()->where('ulid', $value)->exists()) {
                    $fail(__('validation.exists', ['attribute' => __('quantities.fields.source_document')]));
                }
            }],
            'report_remarks' => ['nullable', 'string', 'max:2000'],
        ];
    }

    private function onOperation(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && ! $this->operation()->operationVessels()->where('ulid', $value)->exists()) {
                $fail(__('validation.exists', ['attribute' => __('quantities.fields.vessel')]));
            }
        };
    }

    public function toData(): DischargeReportData
    {
        // A discharge report is written in the discharge port's own clock and stored in UTC.
        $zone = $this->operation()->loadMissing('dischargePort')->dischargePort->zone();
        $local = CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('report_reported_at'), $zone);

        return new DischargeReportData(
            cumulative: (string) $this->input('report_cumulative'),
            unit: UnitOfMeasure::from((string) $this->input('report_unit')),
            reportedAt: ($local ?: CarbonImmutable::now($zone))->utc(),
            source: DischargeReportSource::from((string) $this->input('report_source')),
            operationVessel: $this->filled('report_vessel') ? $this->operation()->operationVessels()->where('ulid', (string) $this->input('report_vessel'))->first() : null,
            sourceDocument: $this->filled('report_document') ? Document::query()->where('ulid', (string) $this->input('report_document'))->first() : null,
            remarks: $this->filled('report_remarks') ? trim((string) $this->input('report_remarks')) : null,
        );
    }
}
