<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Integrations\Contracts\SanctionsList;
use App\Domain\Integrations\Contracts\VesselPositionProvider;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Reporting\Services\VesselRecordReport;
use App\Domain\Vessel\Actions\EnrichVesselParticulars;
use App\Domain\Vessel\Actions\SaveVessel;
use App\Domain\Vessel\Contracts\VesselDataProviderInterface;
use App\Domain\Vessel\Enums\VesselType;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\VesselRequest;
use App\Models\SanctionsScreening;
use App\Models\Vessel;
use App\Models\VesselPositionReport;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\Intl\Countries;

final class VesselController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Vessel::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(VesselType::class)],
        ]);

        return view('vessels.index', [
            'vessels' => Vessel::query()
                ->whereNull('archived_at')
                ->when($filters['q'] ?? null, fn ($q, string $term) => $q->search($term))
                ->when($filters['type'] ?? null, fn ($q, string $type) => $q->where('vessel_type', $type))
                ->orderBy('name')
                ->orderBy('id')
                ->cursorPaginate(15)
                ->withQueryString(),
            'filters' => $filters,
            'typeOptions' => VesselType::options(),
        ]);
    }

    public function create(TenantContext $tenant): View
    {
        Gate::authorize('create', Vessel::class);

        return view('vessels.form', $this->formData(null, $tenant));
    }

    public function store(VesselRequest $request, SaveVessel $save, TenantContext $tenant): RedirectResponse
    {
        $vessel = $save($request->toData($tenant));

        return redirect()->route('vessels.show', $vessel)->with('status', __('vessels.flash.saved'));
    }

    public function show(Request $request, Vessel $vessel, VesselDataProviderInterface $provider, SanctionsList $list, VesselPositionProvider $positions, VesselRecordReport $record): View
    {
        Gate::authorize('view', $vessel);

        return view('vessels.show', [
            'vessel' => $vessel,
            'flagName' => $vessel->flag_country_code !== null && Countries::exists($vessel->flag_country_code)
                ? Countries::getName($vessel->flag_country_code, app()->getLocale())
                : null,
            'providerAvailable' => $provider->isAvailable(),
            'screening' => SanctionsScreening::query()->where('subject_type', $vessel->getMorphClass())
                ->where('subject_id', $vessel->id)->with('clearedBy:id,name')->latest('screened_at')->first(),
            'listConfigured' => $list->isConfigured(),
            'position' => VesselPositionReport::query()->where('vessel_id', $vessel->id)->latest('reported_at')->first(),
            'track' => VesselPositionReport::query()->where('vessel_id', $vessel->id)
                ->latest('reported_at')->limit(12)->get()->reverse()->values()
                ->map(fn (VesselPositionReport $point) => [
                    'lat' => (float) $point->latitude,
                    'lon' => (float) $point->longitude,
                    'reported' => $point->reported_at->toIso8601String(),
                ])->all(),
            'providerConfigured' => $positions->isConfigured(),
            // The sailing record needs operations rights; what it earned needs finance rights as well.
            'record' => $request->user()?->can(Permission::OperationsView->value) === true
                ? $record->for($vessel, $request->user()->can(Permission::FinanceView->value))
                : null,
        ]);
    }

    public function edit(Vessel $vessel, TenantContext $tenant): View
    {
        Gate::authorize('update', $vessel);

        return view('vessels.form', $this->formData($vessel, $tenant));
    }

    public function update(VesselRequest $request, Vessel $vessel, SaveVessel $save, TenantContext $tenant): RedirectResponse
    {
        $save($request->toData($tenant), $vessel);

        return redirect()->route('vessels.show', $vessel)->with('status', __('vessels.flash.saved'));
    }

    public function fetchParticulars(Vessel $vessel, EnrichVesselParticulars $enrich, VesselDataProviderInterface $provider): RedirectResponse
    {
        Gate::authorize('update', $vessel);
        abort_unless($provider->isAvailable(), 404);

        $filled = $enrich($vessel);

        return redirect()->route('vessels.show', $vessel)->with('status', $filled === []
            ? __('vessels.flash.nothing_fetched')
            : trans_choice('vessels.flash.fetched', count($filled), ['count' => count($filled)]));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Vessel $vessel, TenantContext $tenant): array
    {
        $unit = $tenant->requireCompany()->mass_unit;

        return [
            'vessel' => $vessel,
            'typeOptions' => VesselType::options(),
            'countries' => Countries::getNames(app()->getLocale()),
            'massUnits' => UnitOfMeasure::options(Dimension::Mass),
            'defaultUnit' => $unit->value,
            'deadweightValue' => $vessel?->deadweight()?->in($unit, 3)->strippedOfTrailingZeros()->toString(),
        ];
    }
}
