<?php

declare(strict_types=1);

namespace App\Domain\Sof\Actions;

use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Services\SofRules;
use App\Models\Operation;
use App\Models\SofEvent;
use App\Models\User;

final readonly class RecordSofEvent
{
    public function __construct(private SofRules $rules) {}

    public function __invoke(User $actor, Operation $operation, SofEventData $data): SofEvent
    {
        $this->rules->assertValid($operation, $data);

        $event = new SofEvent;
        $event->forceFill([...$data->attributes(), 'operation_id' => $operation->id, 'recorded_by_user_id' => $actor->id])->save();

        return $event;
    }
}
