<?php

declare(strict_types=1);

namespace App\Http\Requests\Sof;

use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Services\SofRules;
use App\Models\Document;
use App\Models\Operation;
use App\Models\SofEvent;
use App\Models\SofEventType;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Times arrive as local wall-clock time of the port on the chosen side and are converted to UTC here.
 */
final class SofEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        $event = $this->route('event');

        return $event instanceof SofEvent
            ? (bool) $this->user()?->can('update', $event)
            : (bool) $this->user()?->can('create', [SofEvent::class, $this->operation()]);
    }

    public function operation(): Operation
    {
        $event = $this->route('event');
        if ($event instanceof SofEvent) {
            return $event->loadMissing('operation')->operation;
        }

        /** @var Operation */
        return $this->route('operation');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', 'ulid', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || ! SofEventType::query()->where('ulid', $value)->exists()) {
                    $fail(__('validation.exists', ['attribute' => __('sof.fields.type')]));
                }
            }],
            'port_side' => ['required', Rule::enum(PortSide::class)],
            'occurred_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ended_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'confidence' => ['required', Rule::in(array_map(fn (DataConfidence $c) => $c->value, SofRules::allowedConfidence()))],
            // An unknown or foreign document must fail loudly, not be silently dropped.
            'source_document' => ['nullable', 'ulid', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && ! Document::query()->where('ulid', $value)->exists()) {
                    $fail(__('validation.exists', ['attribute' => __('sof.fields.source_document')]));
                }
            }],
            'remarks' => ['nullable', 'string', 'max:2000'],
            'reason' => [$this->route('event') instanceof SofEvent ? 'required' : 'nullable', 'string', 'min:5', 'max:2000'],
        ];
    }

    public function toData(): SofEventData
    {
        $operation = $this->operation();
        $side = PortSide::from((string) $this->input('port_side'));
        $zone = $operation->portFor($side)->zone();
        $local = fn (string $key): ?CarbonImmutable => $this->filled($key)
            ? (CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input($key), $zone) ?: null)?->utc()
            : null;

        /** @var SofEventType $type */
        $type = SofEventType::query()->where('ulid', (string) $this->input('type'))->firstOrFail();
        $document = $this->filled('source_document') ? Document::query()->where('ulid', (string) $this->input('source_document'))->first() : null;

        /** @var CarbonImmutable $occurredAt */
        $occurredAt = $local('occurred_at');

        return new SofEventData(
            type: $type,
            portSide: $side,
            occurredAt: $occurredAt,
            endedAt: $local('ended_at'),
            confidence: DataConfidence::from((string) $this->input('confidence')),
            sourceDocument: $document,
            remarks: $this->filled('remarks') ? trim((string) $this->input('remarks')) : null,
        );
    }
}
