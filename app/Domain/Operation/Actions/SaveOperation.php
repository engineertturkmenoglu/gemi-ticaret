<?php

declare(strict_types=1);

namespace App\Domain\Operation\Actions;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Operation\DTOs\OperationData;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Exceptions\InvalidOperation;
use App\Domain\Operation\Services\CompanySequenceGenerator;
use App\Domain\Operation\Services\OperationVesselRegistry;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\OperationStatusChange;
use App\Models\User;
use App\Models\Vessel;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

final readonly class SaveOperation
{
    /**
     * Attributes that can no longer change once key data is locked (see OperationStatus::locksKeyData()).
     */
    private const array KEY_ATTRIBUTES = ['commodity_id', 'load_port_id', 'discharge_port_id', 'supplier_id', 'buyer_id', 'bl_quantity_base', 'bl_quantity_original', 'bl_quantity_unit', 'bl_date'];

    public function __construct(
        private ConnectionInterface $db,
        private CompanySequenceGenerator $sequences,
        private OperationVesselRegistry $registry,
        private AttachVesselToOperation $attach,
        private DetachVesselFromOperation $detach,
    ) {}

    public function __invoke(User $actor, OperationData $data, ?Operation $operation = null): Operation
    {
        $this->assertValid($data);

        return $this->db->transaction(function () use ($actor, $data, $operation): Operation {
            $isNew = $operation === null;
            $operation ??= new Operation;

            $blQuantity = $data->blQuantity();
            $operation->fill([
                'title' => $data->title,
                'commodity_id' => $data->commodity->id,
                'vessel_id' => $data->vessel?->id,
                'load_port_id' => $data->loadPort->id,
                'discharge_port_id' => $data->dischargePort->id,
                'supplier_id' => $data->supplier?->id,
                'buyer_id' => $data->buyer?->id,
                'agent_id' => $data->agent?->id,
                'bl_quantity_base' => $blQuantity?->toStorage(),
                'bl_quantity_original' => $data->blQuantityValue,
                'bl_quantity_unit' => $data->blQuantityUnit?->value,
                'bl_date' => $data->blDate,
                'laycan_start' => $data->laycanStart,
                'laycan_end' => $data->laycanEnd,
                'eta_discharge' => $data->etaDischarge,
                'notes' => $data->notes,
            ]);

            if (! $isNew && $operation->status->locksKeyData()) {
                foreach (self::KEY_ATTRIBUTES as $attribute) {
                    if ($operation->isDirty($attribute)) {
                        throw new InvalidOperation($attribute, 'operations.errors.key_data_locked');
                    }
                }
            }

            if ($isNew) {
                $now = CarbonImmutable::now('UTC');
                $number = $this->sequences->next('operation:'.$now->year);
                $operation->forceFill([
                    'reference' => sprintf('OP-%d-%04d', $now->year, $number),
                    'status' => OperationStatus::Draft,
                    'status_changed_at' => $now,
                ]);
            }

            $operation->save();
            $this->syncLeadVessel($actor, $operation, $data->vessel);

            if ($isNew) {
                $change = new OperationStatusChange;
                $change->forceFill([
                    'operation_id' => $operation->id,
                    'from_status' => null,
                    'to_status' => OperationStatus::Draft,
                    'changed_by_user_id' => $actor->id,
                    'changed_at' => $operation->status_changed_at,
                ])->save();
            }

            return $operation;
        });
    }

    /**
     * The vessel field of the operation form is the lead vessel — the first parcel. Additional
     * vessels are put on the operation one by one on its own screen, so this only ever adds, swaps
     * or removes the first one, and never while something has already been measured against her.
     */
    private function syncLeadVessel(User $actor, Operation $operation, ?Vessel $vessel): void
    {
        $lead = $this->registry->lead($operation);

        if ($lead?->vessel_id === $vessel?->id) {
            return;
        }

        if ($lead !== null && ($lead->transportLegs()->exists() || $lead->figures()->exists())) {
            throw new InvalidOperation('vessel', 'operations.errors.vessel_has_trips');
        }

        if ($vessel === null) {
            if ($lead !== null) {
                ($this->detach)($actor, $lead);
            }

            return;
        }

        if ($this->registry->all($operation)->contains('vessel_id', $vessel->id)) {
            throw new InvalidOperation('vessel', 'operations.errors.vessel_already_on_operation');
        }

        if ($lead === null) {
            ($this->attach)($actor, $operation, $vessel);

            return;
        }

        $lead->forceFill(['vessel_id' => $vessel->id])->save();
        $this->registry->syncLead($operation);
    }

    private function assertValid(OperationData $data): void
    {
        if ($data->loadPort->id === $data->dischargePort->id) {
            throw new InvalidOperation('discharge_port', 'operations.errors.same_ports');
        }

        $quantity = $data->blQuantity();
        if ($quantity !== null && $quantity->dimension !== $data->commodity->primary_measure->dimension()) {
            throw new InvalidOperation('bl_quantity_unit', 'operations.errors.quantity_dimension');
        }
        if ($quantity !== null && ! $quantity->base->isPositive()) {
            throw new InvalidOperation('bl_quantity', 'operations.errors.quantity_positive');
        }

        if ($data->laycanStart !== null && $data->laycanEnd !== null && $data->laycanEnd->lessThan($data->laycanStart)) {
            throw new InvalidOperation('laycan_end', 'operations.errors.laycan_order');
        }

        foreach (['supplier' => CounterpartyType::Supplier, 'buyer' => CounterpartyType::Buyer, 'agent' => CounterpartyType::Agent] as $field => $type) {
            $counterparty = $data->{$field};
            if ($counterparty instanceof Counterparty && ! in_array($type, $counterparty->loadMissing('typeAssignments')->types(), true)) {
                throw new InvalidOperation($field, 'operations.errors.counterparty_type', ['type' => $type->label()]);
            }
        }
    }
}
