<?php

declare(strict_types=1);

namespace App\Domain\Sof\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Exceptions\InvalidSofEvent;
use App\Domain\Sof\Services\SofRules;
use App\Models\SofEvent;
use App\Models\SofEventRevision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Corrections to recorded facts always carry a reason and keep the previous values visible.
 */
final readonly class ReviseSofEvent
{
    public function __construct(
        private ConnectionInterface $db,
        private SofRules $rules,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, SofEvent $event, SofEventData $data, string $reason): SofEvent
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidSofEvent('reason', 'sof.errors.reason_required');
        }

        $this->rules->assertValid($event->loadMissing('operation')->operation, $data);

        return $this->db->transaction(function () use ($actor, $event, $data, $reason): SofEvent {
            $event->forceFill($data->attributes());
            $dirty = array_keys($event->getDirty());

            if ($dirty === []) {
                return $event;
            }

            $old = [];
            $new = [];
            foreach ($dirty as $attribute) {
                $old[$attribute] = $this->plain($event->getOriginal($attribute));
                $new[$attribute] = $this->plain($event->getAttribute($attribute));
            }

            SofEvent::withoutGenericAudit(fn () => $event->save());

            $revision = new SofEventRevision;
            $revision->forceFill([
                'sof_event_id' => $event->id,
                'old_values' => $old,
                'new_values' => $new,
                'reason' => $reason,
                'changed_by_user_id' => $actor->id,
                'changed_at' => CarbonImmutable::now('UTC'),
            ])->save();

            $this->audit->record(AuditEvent::SofEventRevised, $event, $old, $new, reason: $reason, actor: $actor);

            return $event;
        });
    }

    private function plain(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \DateTimeInterface => CarbonImmutable::instance($value)->utc()->format('Y-m-d H:i:s'),
            default => $value,
        };
    }
}
