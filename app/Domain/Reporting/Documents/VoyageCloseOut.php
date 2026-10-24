<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Documents;

use App\Domain\Finance\Services\OperationCostSummary;
use App\Domain\Finance\Services\OperationPnl;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Laytime\Services\LaytimeWorkbench;
use App\Domain\Logistics\Services\CargoChainReport;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotAvailable;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotPossible;
use App\Domain\Reconciliation\Services\ReconciliationEngine;
use App\Domain\Reconciliation\Services\VesselFigureSelector;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;
use App\Domain\Sof\Enums\PortSide;
use App\Models\Anomaly;
use App\Models\CaseFile;
use App\Models\Document;
use App\Models\LaytimeOverride;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Everything one operation came to, gathered for the close-out document: who and what it was, how it moved through
 * its life, where the cargo went, how the laytime ran, what it cost and made, what is still being chased.
 *
 * Every figure is read through the service that owns it — the same ones the operation's own screens use — so the
 * document can never disagree with them. A section the reader may not open on screen is left out of the document
 * too; money is gathered only for a reader allowed to see money.
 */
final readonly class VoyageCloseOut
{
    public function __construct(
        private CargoChainReport $chain,
        private VesselFigureSelector $figures,
        private ReconciliationEngine $reconciliation,
        private LaytimeWorkbench $laytime,
        private OperationCostSummary $costs,
        private OperationPnl $pnl,
        private TenantContext $tenant,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Operation $operation, User $reader, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::now('UTC');
        $currency = $this->tenant->requireCompany()->reporting_currency;
        $operation->loadMissing([
            'commodity', 'vessel', 'loadPort', 'dischargePort', 'supplier', 'buyer', 'agent',
            'operationVessels.vessel', 'contracts.counterparty',
            'statusChanges' => fn ($q) => $q->with('changedBy:id,name')->orderBy('changed_at')->orderBy('id'),
        ]);

        $money = $reader->can(Permission::FinanceView->value);
        $can = [
            'quantities' => $reader->can('viewVesselFigures', [MeasurementEvent::class, $operation]),
            'reconciliation' => $reader->can(Permission::ReconciliationView->value),
            'laytime' => $reader->can(Permission::LaytimeView->value),
            'claims' => $reader->can(Permission::CasesView->value),
            'exceptions' => $reader->can(Permission::ReconciliationView->value),
            'documents' => $reader->can(Permission::DocumentsView->value),
            'money' => $money,
        ];

        return [
            'operation' => $operation,
            'can' => $can,
            'currency' => $currency,
            'asOf' => $asOf,
            'chain' => $can['quantities'] ? $this->chain->for($operation) : null,
            'figures' => $can['quantities'] ? $this->figures($operation) : [],
            'reconciliation' => $can['reconciliation'] ? $this->reconciliation($operation) : null,
            'laytime' => $can['laytime'] ? $this->laytime($operation) : null,
            'costs' => $money ? $this->costs->for($operation, $currency) : null,
            'pnl' => $money ? $this->pnl->for($operation, $currency, $asOf) : null,
            'claims' => $can['claims'] ? CaseFile::query()->where('operation_id', $operation->id)->with('counterparty:id,name')->orderBy('id')->get() : collect(),
            'exceptions' => $can['exceptions'] ? $this->exceptions($operation) : null,
            'documents' => $can['documents'] ? Document::query()->where('documentable_type', $operation->getMorphClass())
                ->where('documentable_id', $operation->id)->with('uploadedBy:id,name')->orderBy('created_at')->orderBy('id')->get() : collect(),
        ];
    }

    /**
     * The papers of each ship as they currently stand (corrections replace what they correct), grouped by ship.
     *
     * @return list<array{vessel: string, kind: VesselFigureKind|null, measurement: MeasurementEvent}>
     */
    private function figures(Operation $operation): array
    {
        $rows = [];
        $current = EloquentCollection::make($this->figures->current($operation)->all())->load(['operationVessel.vessel:id,name', 'surveyor:id,name']);
        foreach ($current as $measurement) {
            /** @var MeasurementEvent $measurement */
            $vessel = $measurement->operationVessel !== null ? $measurement->operationVessel->vessel : $operation->vessel;
            $rows[] = [
                'vessel' => $vessel !== null ? $vessel->name : '—',
                'kind' => VesselFigureKind::fromMeasurement($measurement->point, $measurement->method, $measurement->port_side),
                'measurement' => $measurement,
            ];
        }

        return $rows;
    }

    /**
     * @return array{result: ReconciliationResult|null, missing: list<string>, unavailable: string|null}
     */
    private function reconciliation(Operation $operation): array
    {
        try {
            return ['result' => $this->reconciliation->reconcile($operation), 'missing' => [], 'unavailable' => null];
        } catch (ReconciliationNotPossible $e) {
            return ['result' => null, 'missing' => $e->missing, 'unavailable' => null];
        } catch (ReconciliationNotAvailable $e) {
            return ['result' => null, 'missing' => [], 'unavailable' => $e->strategy->value];
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function laytime(Operation $operation): array
    {
        return [
            ...$this->laytime->for($operation, PortSide::Discharge),
            'overrides' => LaytimeOverride::query()->where('operation_id', $operation->id)->whereNull('revoked_at')
                ->with(['createdBy:id,name', 'sofEvent.type'])->orderBy('created_at')->get(),
        ];
    }

    /**
     * @return array{bySeverity: array<string, int>, open: Collection<int, Anomaly>, total: int, resolved: int}
     */
    private function exceptions(Operation $operation): array
    {
        $all = Anomaly::query()->where('operation_id', $operation->id)->get();
        $open = $all->filter(fn (Anomaly $a) => $a->status->isActive())->sortByDesc(fn (Anomaly $a) => $a->severity->rank())->values();
        $bySeverity = [];
        foreach ($open as $anomaly) {
            $bySeverity[$anomaly->severity->value] = ($bySeverity[$anomaly->severity->value] ?? 0) + 1;
        }

        return ['bySeverity' => $bySeverity, 'open' => $open, 'total' => $all->count(), 'resolved' => $all->count() - $open->count()];
    }
}
