<?php

declare(strict_types=1);

namespace App\Http\Controllers\Trips;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Evidence\Actions\AttachTicketPhoto;
use App\Domain\Evidence\Exceptions\PhotoRejected;
use App\Domain\Logistics\Actions\CancelTransportLeg;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\Actions\SupersedeMeasurement;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Logistics\Exceptions\InvalidTrip;
use App\Domain\Logistics\Services\CargoChainReport;
use App\Domain\Logistics\Services\IdentifierNormalizer;
use App\Domain\Logistics\Services\TripSummary;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Services\OperationLogistics;
use App\Domain\Operation\Services\OperationVesselRegistry;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Time\Services\DisplayTime;
use App\Http\Controllers\Controller;
use App\Http\Requests\Trips\TruckArrivalRequest;
use App\Http\Requests\Trips\TruckLoadRequest;
use App\Models\Counterparty;
use App\Models\Driver;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\TransportAsset;
use App\Models\TransportLeg;
use App\Models\User;
use App\Support\Export\CsvStream;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class TripController extends Controller
{
    public function index(Request $request, Operation $operation, TripSummary $summary, IdentifierNormalizer $normalizer, TenantContext $tenant, OperationVesselRegistry $vessels, CargoChainReport $chain, OperationLogistics $logistics): View
    {
        Gate::authorize('viewAny', [TransportLeg::class, $operation]);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', Rule::enum(LegStatus::class)],
            'vessel' => ['nullable', 'ulid'],
        ]);

        $legs = $operation->transportLegs()
            ->with(['measurements' => fn ($q) => $q->orderBy('id'), 'measurements.photoEvidence.document', 'carrier:id,name', 'driver:id,full_name,anonymized_at', 'operationVessel.vessel:id,ulid,name'])
            ->when($filters['vessel'] ?? null, fn ($q, string $ulid) => $q->whereHas('operationVessel', fn ($v) => $v->where('ulid', $ulid)))
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->where(fn ($w) => $w
                ->where('vehicle_identifier', 'like', '%'.$normalizer->normalize($term).'%')
                ->orWhere('waybill_number', $term)
                ->orWhereHas('measurements', fn ($m) => $m->where('ticket_number', $term))))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->orderByDesc('sequence')
            ->orderByDesc('id')
            ->cursorPaginate(50)->withQueryString();

        return view('trips.index', [
            'operation' => $operation->loadMissing(['dischargePort', 'vessel']),
            'legs' => $legs,
            'summary' => $summary->for($operation),
            'chain' => $chain->for($operation),
            'logistics' => $logistics->for($operation),
            'vessels' => $vessels->options($operation),
            'filters' => $filters,
            'zone' => $operation->dischargePort->zone(),
            'unit' => $tenant->requireCompany()->mass_unit,
        ]);
    }

    /**
     * The trip list as a spreadsheet: the same filters, the weights both ends, and the difference.
     */
    public function export(Request $request, Operation $operation, IdentifierNormalizer $normalizer, CsvStream $csv, DisplayTime $time): StreamedResponse
    {
        Gate::authorize('viewAny', [TransportLeg::class, $operation]);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', Rule::enum(LegStatus::class)],
            'vessel' => ['nullable', 'ulid'],
        ]);

        $zone = $operation->loadMissing('dischargePort')->dischargePort->zone();
        $query = $operation->transportLegs()
            ->with(['measurements' => fn ($q) => $q->current(), 'carrier:id,name', 'operationVessel.vessel:id,name'])
            ->when($filters['vessel'] ?? null, fn ($q, string $ulid) => $q->whereHas('operationVessel', fn ($v) => $v->where('ulid', $ulid)))
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->where('vehicle_identifier', 'like', '%'.$normalizer->normalize($term).'%'))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->orderBy('sequence');

        $port = MeasurementPoint::WeighbridgePort;
        $destination = MeasurementPoint::WeighbridgeDestination;

        return $csv->download('trips-'.$operation->reference.'.csv', [
            '#', __('trips.fields.vessel'), __('trips.fields.vehicle'), __('trips.fields.carrier'),
            __('operations.fields.status'), __('trips.port'), __('trips.destination'), __('trips.difference'),
            __('trips.fields.measured_at'), __('trips.fields.waybill_number'),
        ], function (callable $write) use ($query, $port, $destination, $time, $zone): void {
            $query->chunk(200, function ($legs) use ($write, $port, $destination, $time, $zone): void {
                /** @var TransportLeg $leg */
                foreach ($legs as $leg) {
                    $out = $leg->measurementAt($port);
                    $in = $leg->measurementAt($destination);
                    $variance = $leg->variance($port, $destination);

                    $write([
                        (string) $leg->sequence,
                        (string) $leg->operationVessel?->vessel->name,
                        (string) $leg->vehicle_display,
                        (string) $leg->carrier?->name,
                        $leg->status->label(),
                        $out !== null ? $out->quantity()->toStorage() : '',
                        $in !== null ? $in->quantity()->toStorage() : '',
                        $variance !== null ? $variance->toStorage() : '',
                        $leg->departed_at !== null ? $time->format($leg->departed_at, $zone) : '',
                        (string) $leg->waybill_number,
                    ]);
                }
            });
        });
    }

    public function capture(Request $request, Operation $operation, IdentifierNormalizer $normalizer, TenantContext $tenant, OperationVesselRegistry $vessels): View
    {
        Gate::authorize('capture', [TransportLeg::class, $operation]);

        $zone = $operation->loadMissing('dischargePort')->dischargePort->zone();
        $search = $request->string('vehicle')->toString();

        return view('trips.capture', [
            'operation' => $operation,
            'nowLocal' => CarbonImmutable::now($zone)->format('Y-m-d\TH:i'),
            'carriers' => Counterparty::query()->active()->ofType(CounterpartyType::Carrier)->orderBy('name')->limit(200)->pluck('name', 'ulid')->all(),
            'drivers' => Driver::query()->active()->orderBy('full_name')->limit(500)->pluck('full_name', 'ulid')->all(),
            'plates' => TransportAsset::query()->active()->where('kind', 'truck')->orderBy('identifier')->limit(500)->pluck('display_identifier')->all(),
            'units' => UnitOfMeasure::options(Dimension::Mass),
            'unit' => $tenant->requireCompany()->mass_unit->value,
            // Which ship the truck is loaded from; compulsory as soon as the operation has two.
            'vessels' => $vessels->options($operation),
            'inTransit' => $operation->transportLegs()->where('status', LegStatus::InTransit)
                ->when($search !== '', fn ($q) => $q->where('vehicle_identifier', 'like', '%'.$normalizer->normalize($search).'%'))
                ->with(['measurements' => fn ($q) => $q->current()])
                ->orderBy('departed_at')->limit(100)->get(),
            'search' => $search,
        ]);
    }

    public function offline(Operation $operation): View
    {
        Gate::authorize('capture', [TransportLeg::class, $operation]);

        return view('trips.offline', ['operation' => $operation->loadMissing('dischargePort')]);
    }

    public function storeLoad(TruckLoadRequest $request, Operation $operation, RecordTruckLoad $record, AttachTicketPhoto $attach): RedirectResponse
    {
        try {
            $leg = $record($this->actor($request), $operation, $request->toData($operation->loadMissing('dischargePort')));
        } catch (InvalidTrip $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return $this->withPhoto($request, $attach, $leg->unsetRelation('measurements')->measurementAt(MeasurementPoint::WeighbridgePort),
            redirect()->route('operations.trips.capture', $operation)->with('status', __('trips.flash.loaded', ['vehicle' => $leg->vehicle_display, 'sequence' => $leg->sequence])));
    }

    public function storeArrival(TruckArrivalRequest $request, TransportLeg $leg, RecordTruckArrival $record, AttachTicketPhoto $attach): RedirectResponse
    {
        try {
            $leg = $record($this->actor($request), $leg, $request->toData($leg));
        } catch (InvalidTrip $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return $this->withPhoto($request, $attach, $leg->unsetRelation('measurements')->measurementAt(MeasurementPoint::WeighbridgeDestination),
            redirect()->route('operations.trips.capture', $leg->operation)->with('status', __('trips.flash.arrived', ['vehicle' => $leg->vehicle_display, 'sequence' => $leg->sequence])));
    }

    /**
     * The trip is recorded even when its optional photo is rejected; the user sees why.
     */
    private function withPhoto(Request $request, AttachTicketPhoto $attach, ?MeasurementEvent $measurement, RedirectResponse $response): RedirectResponse
    {
        $photo = $request->file('photo');
        if (! $photo instanceof UploadedFile || $measurement === null) {
            return $response;
        }

        try {
            $attach($this->actor($request), $measurement, $photo);
        } catch (PhotoRejected $e) {
            return $response->withErrors(['photo' => __($e->translationKey)]);
        }

        return $response;
    }

    public function supersede(Request $request, MeasurementEvent $measurement, SupersedeMeasurement $supersede): RedirectResponse
    {
        $leg = $measurement->loadMissing('leg')->leg;
        abort_if($leg === null, 404);
        Gate::authorize('manage', $leg);

        $validated = $request->validate([
            'gross' => ['nullable', 'decimal:0,3', 'gt:0'],
            'tare' => ['nullable', 'decimal:0,3', 'gt:0'],
            'net' => ['nullable', 'decimal:0,3', 'gt:0'],
            'unit' => ['required', Rule::in(array_map(fn (UnitOfMeasure $u) => $u->value, UnitOfMeasure::forDimension(Dimension::Mass)))],
            'ticket_number' => ['nullable', 'string', 'max:60'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
        ]);

        try {
            $supersede(
                $this->actor($request),
                $measurement,
                WeighbridgeReading::from($validated['gross'] ?? null, $validated['tare'] ?? null, $validated['net'] ?? null, UnitOfMeasure::from($validated['unit'])),
                DataConfidence::Confirmed,
                $validated['ticket_number'] ?? null,
                $validated['reason'],
            );
        } catch (InvalidTrip $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.trips.index', $leg->loadMissing('operation')->operation)->with('status', __('trips.flash.corrected'));
    }

    public function cancel(Request $request, TransportLeg $leg, CancelTransportLeg $cancel): RedirectResponse
    {
        Gate::authorize('manage', $leg);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);

        try {
            $cancel($this->actor($request), $leg, $validated['reason']);
        } catch (InvalidTrip $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.trips.index', $leg->loadMissing('operation')->operation)->with('status', __('trips.flash.cancelled'));
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
