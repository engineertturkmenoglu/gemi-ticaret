<?php

declare(strict_types=1);

namespace App\Domain\Contract\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Contract\Exceptions\InvalidContractTerms;
use App\Models\Contract;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;

final readonly class LinkContractToOperation
{
    public function __construct(
        private ConnectionInterface $db,
        private TenantContext $tenant,
        private AuditLogger $audit,
    ) {}

    public function link(User $actor, Contract $contract, Operation $operation): void
    {
        if ($contract->commodity_id !== null && $contract->commodity_id !== $operation->commodity_id) {
            throw new InvalidContractTerms('operation', 'contracts.errors.commodity_mismatch');
        }

        $this->db->transaction(function () use ($actor, $contract, $operation): void {
            if ($contract->operations()->whereKey($operation->id)->exists()) {
                return;
            }

            $contract->operations()->attach($operation->id, ['company_id' => $this->tenant->requireCompanyId(), 'created_at' => now()]);
            $this->audit->record(AuditEvent::ContractLinked, $contract, new: ['operation' => $operation->reference], actor: $actor);
        });
    }

    public function unlink(User $actor, Contract $contract, Operation $operation): void
    {
        $this->db->transaction(function () use ($actor, $contract, $operation): void {
            if ($contract->operations()->detach($operation->id) > 0) {
                $this->audit->record(AuditEvent::ContractUnlinked, $contract, old: ['operation' => $operation->reference], actor: $actor);
            }
        });
    }
}
