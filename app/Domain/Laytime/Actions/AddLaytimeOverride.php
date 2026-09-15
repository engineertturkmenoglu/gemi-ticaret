<?php

declare(strict_types=1);

namespace App\Domain\Laytime\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Domain\Laytime\Enums\LaytimeOverrideField as Field;
use App\Domain\Laytime\Exceptions\InvalidLaytimeOverride;
use App\Domain\Laytime\Exceptions\LaytimeNotPossible;
use App\Domain\Laytime\Services\LaytimeInputsLoader;
use App\Domain\Sof\Enums\PortSide;
use App\Models\LaytimeOverride;
use App\Models\Operation;
use App\Models\SofEvent;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * Records a manual change to a laytime input with its reason and the value it replaces. A newer override of
 * the same single fact replaces the older one (which is revoked, not deleted).
 */
final readonly class AddLaytimeOverride
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
        private LaytimeInputsLoader $loader,
    ) {}

    /**
     * @param  array<string, string|null>  $value  at | hours | effect | from, to, effect, label
     */
    public function __invoke(User $actor, Operation $operation, PortSide $side, Field $field, array $value, string $reason, ?SofEvent $event = null): LaytimeOverride
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidLaytimeOverride('reason', 'laytime.errors.reason_required');
        }

        $new = $this->normalize($field, $value, $operation, $side, $event);
        $old = $this->currentValue($operation, $side, $field, $event);

        return $this->db->transaction(function () use ($actor, $operation, $side, $field, $new, $old, $reason, $event): LaytimeOverride {
            Operation::query()->whereKey($operation->id)->lockForUpdate()->first();

            if ($field->isSingle() || $field === Field::PeriodEffect) {
                LaytimeOverride::query()->where('operation_id', $operation->id)->where('port_side', $side)->where('field', $field)
                    ->when($field === Field::PeriodEffect, fn ($q) => $q->where('sof_event_id', $event?->id))->active()->get()
                    ->each(fn (LaytimeOverride $previous) => LaytimeOverride::withoutGenericAudit(fn () => $previous->forceFill([
                        'revoked_at' => CarbonImmutable::now('UTC'), 'revoked_by_user_id' => $actor->id, 'revoke_reason' => __('laytime.replaced'),
                    ])->save()));
            }

            $override = new LaytimeOverride;
            LaytimeOverride::withoutGenericAudit(fn () => $override->forceFill([
                'operation_id' => $operation->id, 'port_side' => $side, 'field' => $field, 'sof_event_id' => $event?->id,
                'old_value' => $old, 'new_value' => $new, 'reason' => $reason, 'created_by_user_id' => $actor->id,
            ])->save());

            $this->audit->record(AuditEvent::LaytimeOverrideAdded, $override, $old ?? [], $new,
                metadata: ['operation' => $operation->ulid, 'field' => $field->value, 'side' => $side->value, 'sof_event' => $event?->ulid], reason: $reason, actor: $actor);

            return $override;
        });
    }

    /**
     * @param  array<string, string|null>  $value
     * @return array<string, string|int|null>
     */
    private function normalize(Field $field, array $value, Operation $operation, PortSide $side, ?SofEvent $event): array
    {
        $instant = function (?string $raw, string $key): string {
            try {
                return CarbonImmutable::parse((string) $raw, 'UTC')->utc()->startOfMinute()->toIso8601ZuluString();
            } catch (Throwable) {
                throw new InvalidLaytimeOverride($key, 'laytime.errors.time');
            }
        };

        return match ($field) {
            Field::NorTenderedAt, Field::CommencedAt, Field::CompletedAt => ['at' => $instant($value['at'] ?? null, 'at')],
            Field::NoticeHours => is_numeric($value['hours'] ?? null) && (int) $value['hours'] >= 0 && (int) $value['hours'] <= 240 && ! str_contains((string) $value['hours'], '.')
                ? ['hours' => (int) $value['hours']] : throw new InvalidLaytimeOverride('hours', 'laytime.errors.notice_hours'),
            Field::AllowedHours => $this->hours($value['hours'] ?? null),
            Field::PeriodEffect => $this->periodEffect($value, $operation, $side, $event),
            Field::ExtraPeriod => $this->extraPeriod($value, $instant),
        };
    }

    /**
     * @return array<string, string>
     */
    private function hours(?string $hours): array
    {
        try {
            $decimal = BigDecimal::of((string) $hours);
        } catch (Throwable) {
            throw new InvalidLaytimeOverride('hours', 'laytime.errors.allowed_hours');
        }
        if (! $decimal->isPositive() || $decimal->getScale() > 2 || $decimal->isGreaterThan(9999)) {
            throw new InvalidLaytimeOverride('hours', 'laytime.errors.allowed_hours');
        }

        return ['hours' => (string) $decimal];
    }

    /**
     * @param  array<string, string|null>  $value
     * @return array<string, string>
     */
    private function periodEffect(array $value, Operation $operation, PortSide $side, ?SofEvent $event): array
    {
        $effect = LaytimeEffect::tryFrom((string) ($value['effect'] ?? ''));
        if ($event === null || $event->operation_id !== $operation->id || $event->port_side !== $side || ! $event->loadMissing('type')->type->is_period || $effect === null) {
            throw new InvalidLaytimeOverride('event', 'laytime.errors.period');
        }

        return ['effect' => $effect->value];
    }

    /**
     * @param  array<string, string|null>  $value
     * @param  callable(?string, string): string  $instant
     * @return array<string, string>
     */
    private function extraPeriod(array $value, callable $instant): array
    {
        $from = $instant($value['from'] ?? null, 'from');
        $to = $instant($value['to'] ?? null, 'to');
        $effect = LaytimeEffect::tryFrom((string) ($value['effect'] ?? ''));
        $label = trim((string) ($value['label'] ?? ''));
        if ($to <= $from) {
            throw new InvalidLaytimeOverride('to', 'laytime.errors.period_order');
        }
        if ($effect === null || $label === '' || mb_strlen($label) > 100) {
            throw new InvalidLaytimeOverride('label', 'laytime.errors.extra_period');
        }

        return ['from' => $from, 'to' => $to, 'effect' => $effect->value, 'label' => $label];
    }

    /**
     * @return array<string, string|int|null>|null
     */
    private function currentValue(Operation $operation, PortSide $side, Field $field, ?SofEvent $event): ?array
    {
        try {
            $loaded = $this->loader->load($operation, $side);
        } catch (LaytimeNotPossible) {
            return null;
        }
        $in = $loaded->inputs;

        return match ($field) {
            Field::NorTenderedAt => ['at' => $in->norTenderedAt?->toIso8601ZuluString()],
            Field::CommencedAt => ['at' => $in->commencedAt?->toIso8601ZuluString()],
            Field::CompletedAt => ['at' => $in->completedAt?->toIso8601ZuluString()],
            Field::NoticeHours => ['hours' => $in->noticeHours],
            Field::AllowedHours => ['minutes' => $in->allowance->minutes()],
            Field::PeriodEffect => ['effect' => collect($loaded->sofPeriods)->first(fn (array $p) => $p['event']->id === $event?->id)['effect']->value ?? null],
            Field::ExtraPeriod => null,
        };
    }
}
