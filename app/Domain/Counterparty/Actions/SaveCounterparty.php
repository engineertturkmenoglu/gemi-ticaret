<?php

declare(strict_types=1);

namespace App\Domain\Counterparty\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Counterparty\DTOs\CounterpartyData;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;

final readonly class SaveCounterparty
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, CounterpartyData $data, ?Counterparty $counterparty = null): Counterparty
    {
        if ($data->types === []) {
            throw new InvalidArgumentException('A counterparty needs at least one type.');
        }

        return $this->db->transaction(function () use ($actor, $data, $counterparty): Counterparty {
            $counterparty ??= new Counterparty;
            $counterparty->fill($data->attributes())->save();

            $before = $counterparty->typeAssignments()->pluck('type')->map(fn (CounterpartyType|string $t): string => $t instanceof CounterpartyType ? $t->value : $t)->sort()->values()->all();
            $after = collect($data->types)->map(fn (CounterpartyType $t): string => $t->value)->unique()->sort()->values()->all();

            if ($before !== $after) {
                $counterparty->typeAssignments()->whereNotIn('type', $after)->delete();

                foreach (array_diff($after, $before) as $type) {
                    $assignment = new CounterpartyTypeAssignment;
                    $assignment->forceFill(['counterparty_id' => $counterparty->id, 'type' => $type])->save();
                }

                $this->audit->record(AuditEvent::ModelUpdated, $counterparty, ['types' => $before], ['types' => $after], actor: $actor);
            }

            return $counterparty->unsetRelation('typeAssignments');
        });
    }
}
