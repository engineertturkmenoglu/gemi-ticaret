<?php

declare(strict_types=1);

namespace App\Http\Controllers\Trips;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Logistics\Exceptions\InvalidTrip;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Services\OperationVesselRegistry;
use App\Http\Controllers\Controller;
use App\Http\Requests\Trips\CaptureArrivalRequest;
use App\Http\Requests\Trips\CaptureLoadRequest;
use App\Models\Counterparty;
use App\Models\Driver;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\OperationVessel;
use App\Models\TransportAsset;
use App\Models\TransportLeg;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * Same-origin JSON endpoints of the offline capture app (session + CSRF, tenant-scoped).
 */
final class CaptureApiController extends Controller
{
    public function bootstrap(Operation $operation, TenantContext $tenant, OperationVesselRegistry $vessels): JsonResponse
    {
        Gate::authorize('capture', [TransportLeg::class, $operation]);
        $operation->loadMissing(['dischargePort', 'vessel']);

        return response()->json([
            'operation' => [
                'id' => $operation->ulid,
                'reference' => $operation->reference,
                'vessel' => $operation->vessel?->name,
                'port' => $operation->dischargePort->name,
                'timezone' => $operation->dischargePort->timezone,
            ],
            // The vessels a truck can be loaded from; the field is compulsory offline too once there are two.
            'vessels' => $vessels->all($operation)->map(fn (OperationVessel $parcel) => ['id' => $parcel->ulid, 'name' => $parcel->vessel->name])->values()->all(),
            'default_unit' => $tenant->requireCompany()->mass_unit->value,
            'units' => UnitOfMeasure::options(Dimension::Mass),
            'carriers' => Counterparty::query()->active()->ofType(CounterpartyType::Carrier)->orderBy('name')->limit(200)->get(['ulid', 'name'])->map(fn ($c) => ['id' => $c->ulid, 'name' => $c->name])->all(),
            'drivers' => Driver::query()->active()->orderBy('full_name')->limit(500)->get(['ulid', 'full_name'])->map(fn ($d) => ['id' => $d->ulid, 'name' => $d->full_name])->all(),
            'plates' => TransportAsset::query()->active()->where('kind', 'truck')->orderBy('identifier')->limit(500)->pluck('display_identifier')->all(),
            'in_transit' => $operation->transportLegs()->where('status', LegStatus::InTransit)->orderBy('departed_at')->limit(300)
                ->get(['ulid', 'client_uuid', 'vehicle_display', 'sequence', 'departed_at'])
                ->map(fn (TransportLeg $l) => ['id' => $l->ulid, 'client_uuid' => $l->client_uuid, 'vehicle' => $l->vehicle_display, 'sequence' => $l->sequence, 'departed_at' => $l->departed_at?->toIso8601ZuluString()])->all(),
            'generated_at' => now()->toIso8601ZuluString(),
        ]);
    }

    public function load(CaptureLoadRequest $request, Operation $operation, RecordTruckLoad $record): JsonResponse
    {
        try {
            $leg = $record($this->actor($request), $operation->loadMissing('dischargePort'), $request->toData($operation));
        } catch (InvalidTrip $e) {
            return $this->invalid($e);
        }

        return response()->json([
            'leg' => ['id' => $leg->ulid, 'sequence' => $leg->sequence, 'client_uuid' => $leg->client_uuid],
        ], $leg->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    public function arrival(CaptureArrivalRequest $request, Operation $operation, RecordTruckArrival $record): JsonResponse
    {
        $leg = $request->leg($operation);
        if ($leg === null) {
            // Most likely the load has not been synced yet; the client keeps the arrival queued.
            return response()->json(['message' => __('trips.offline.leg_unknown'), 'code' => 'leg_unknown'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $alreadyRecorded = MeasurementEvent::query()->where('client_uuid', (string) $request->input('client_uuid'))->exists();

        try {
            $record($this->actor($request), $leg, $request->toData($operation));
        } catch (InvalidTrip $e) {
            return $this->invalid($e);
        }

        return response()->json(['leg' => ['id' => $leg->ulid, 'sequence' => $leg->sequence]], $alreadyRecorded ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    private function invalid(InvalidTrip $e): JsonResponse
    {
        return response()->json([
            'message' => __($e->translationKey),
            'code' => $e->translationKey,
            'errors' => [$e->field => [__($e->translationKey)]],
        ], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
