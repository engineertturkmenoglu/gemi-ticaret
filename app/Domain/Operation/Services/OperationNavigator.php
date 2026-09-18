<?php

declare(strict_types=1);

namespace App\Domain\Operation\Services;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Operation\ValueObjects\OperationSection;
use App\Models\Anomaly;
use App\Models\CaseFile;
use App\Models\Cost;
use App\Models\Invoice;
use App\Models\LaytimeCalculation;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\ReconciliationRun;
use App\Models\SofEvent;
use App\Models\TransportLeg;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Everything that belongs to one operation, in the order the work happens: the statement of facts, the
 * trucks, the quantities, what went wrong, the reconciliation, the laytime, the money. Each entry is
 * only offered to someone allowed to open it, and carries the one number worth seeing before you click.
 *
 * The same list drives the operation screen and the bar on every screen underneath it, so wherever you
 * are in an operation, every other part of it is one click away.
 */
final readonly class OperationNavigator
{
    /**
     * @return list<OperationSection>
     */
    public function sections(Operation $operation, ?User $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        $gate = Gate::forUser($user);
        $sections = [];

        $add = function (string $key, bool $allowed, string $url, ?callable $count = null, bool $attention = false) use (&$sections): void {
            if (! $allowed) {
                return;
            }
            $value = $count === null ? null : $count();
            $sections[] = new OperationSection($key, __('operations.sections_nav.'.$key), $url, $value, $attention && ($value ?? 0) > 0);
        };

        $add('overview', true, route('operations.show', $operation));

        $add('sof', $gate->allows('viewAny', [SofEvent::class, $operation]),
            route('operations.sof.index', $operation),
            fn (): int => $operation->sofEvents()->count());

        $add('trips', $gate->allows('viewAny', [TransportLeg::class, $operation]),
            route('operations.trips.index', $operation),
            fn (): int => $operation->transportLegs()->where('status', '!=', LegStatus::Cancelled)->count());

        $add('quantities', $gate->allows('viewVesselFigures', [MeasurementEvent::class, $operation]),
            route('operations.quantities.index', $operation),
            fn (): int => $operation->measurements()->whereNull('transport_leg_id')->whereNull('superseded_at')->count());

        $add('exceptions', $gate->allows('viewAny', [Anomaly::class, $operation]),
            route('operations.anomalies.index', $operation),
            fn (): int => Anomaly::query()->where('operation_id', $operation->id)->active()->count(),
            attention: true);

        $add('reconciliation', $gate->allows('view', [ReconciliationRun::class, $operation]),
            route('operations.reconciliation.show', $operation));

        $add('laytime', $gate->allows('view', [LaytimeCalculation::class, $operation]),
            route('operations.laytime.show', $operation));

        $add('cases', $gate->allows('viewAny', CaseFile::class),
            route('cases.index', ['operation' => $operation->ulid]),
            fn (): int => CaseFile::query()->where('operation_id', $operation->id)
                ->whereNotIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff])->count(),
            attention: true);

        $add('costs', $gate->allows('view', [Cost::class, $operation]),
            route('operations.costs.index', $operation));

        $add('invoices', $gate->allows('viewAny', Invoice::class),
            route('invoices.index', ['operation' => $operation->ulid]),
            fn (): int => Invoice::query()->where('operation_id', $operation->id)->count());

        $add('pnl', $gate->allows('view', [Cost::class, $operation]),
            route('operations.pnl', $operation));

        $add('explanation', $gate->allows('explain', $operation),
            route('operations.explanation', $operation));

        return $sections;
    }
}
