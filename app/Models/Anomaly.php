<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Anomaly\Enums\AnomalySeverity;
use App\Domain\Anomaly\Enums\AnomalyStatus;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Services\QuantityFormatter;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Numbers\LocaleDecimalFormatter;
use App\Support\Tenancy\BelongsToCompany;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A detected exception on an operation (a trip, a figure, a photo, a contract or the operation itself).
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property AnomalyRule $rule
 * @property string $subject_type
 * @property int $subject_id
 * @property string $dedupe_key
 * @property AnomalySeverity $severity
 * @property AnomalyStatus $status
 * @property array<string, string|int> $context
 * @property Dimension|null $dimension
 * @property string|null $quantity_base
 * @property CarbonImmutable $first_detected_at
 * @property CarbonImmutable $last_detected_at
 * @property CarbonImmutable|null $resolved_at
 * @property string|null $status_reason
 * @property int|null $status_changed_by_user_id
 * @property CarbonImmutable|null $status_changed_at
 * @property-read Operation $operation
 * @property-read Model|null $subject
 * @property-read User|null $statusChangedBy
 */
class Anomaly extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rule' => AnomalyRule::class,
            'severity' => AnomalySeverity::class,
            'status' => AnomalyStatus::class,
            'context' => 'array',
            'dimension' => Dimension::class,
            'quantity_base' => 'decimal:3',
            'first_detected_at' => 'immutable_datetime',
            'last_detected_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
            'status_changed_at' => 'immutable_datetime',
        ];
    }

    public static function dedupeKey(AnomalyRule $rule, string $subjectType, int $subjectId): string
    {
        return hash('sha256', $rule->value.'|'.$subjectType.'|'.$subjectId);
    }

    public function quantity(): ?Quantity
    {
        return $this->quantity_base !== null && $this->dimension !== null ? Quantity::fromStorage($this->quantity_base, $this->dimension) : null;
    }

    /**
     * Context is stored locale-neutral; numbers and keys are formatted for the reader here.
     */
    public function description(): string
    {
        $locale = app()->getLocale();
        $display = [];
        foreach ($this->context as $key => $value) {
            $display[$key] = match (true) {
                $key === 'comparison' => (string) __('reconciliation.comparisons.'.$value),
                $key === 'stage' => (string) __('reconciliation.stages.'.$value),
                $key === 'flags' => implode(', ', array_map(fn (string $flag) => (string) __('evidence.flags.'.$flag), array_filter(explode(',', (string) $value)))),
                str_ends_with($key, '_qty') => app(QuantityFormatter::class)->format(Quantity::fromStorage((string) $value, Dimension::tryFrom((string) ($this->context['dimension'] ?? '')) ?? Dimension::Mass), scale: 3),
                str_ends_with($key, '_kg') => LocaleDecimalFormatter::number(BigDecimal::of((string) $value), 0, $locale),
                str_ends_with($key, '_pct') => LocaleDecimalFormatter::number(BigDecimal::of((string) $value), 2, $locale),
                $key === 'time_bar' => CarbonImmutable::parse((string) $value)->format('d.m.Y'),
                str_ends_with($key, '_hours') => LocaleDecimalFormatter::number(BigDecimal::of((string) $value), 1, $locale),
                default => $value,
            };
        }

        return $this->rule->describe($display);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereIn('status', [AnomalyStatus::Open, AnomalyStatus::Acknowledged]);
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function statusChangedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_changed_by_user_id');
    }
}
