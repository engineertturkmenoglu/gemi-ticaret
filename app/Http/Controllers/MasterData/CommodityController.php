<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Domain\Cargo\Actions\SaveCommodity;
use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;
use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Cargo\Exceptions\InvalidCargoDefinition;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\CommodityRequest;
use App\Models\Commodity;
use App\Models\Port;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class CommodityController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Commodity::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'cargo_type' => ['nullable', Rule::enum(CargoType::class)],
        ]);

        $commodities = Commodity::query()
            ->active()
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))
            ->when($filters['cargo_type'] ?? null, fn ($q, string $type) => $q->where('cargo_type', $type))
            ->orderBy('name')
            ->orderBy('id')
            ->cursorPaginate(15)
            ->withQueryString();
        // Counted after the page is cut: a counted subselect cannot be part of a cursor's sort columns.
        EloquentCollection::make($commodities->items())->loadCount('toleranceProfiles');

        return view('commodities.index', [
            'commodities' => $commodities,
            'filters' => $filters,
            'typeOptions' => CargoType::options(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Commodity::class);

        return view('commodities.form', $this->formData(null));
    }

    public function store(CommodityRequest $request, SaveCommodity $save): RedirectResponse
    {
        try {
            $commodity = $save($request->toData());
        } catch (InvalidCargoDefinition $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('commodities.show', $commodity)->with('status', __('cargo.flash.saved'));
    }

    public function show(Commodity $commodity): View
    {
        Gate::authorize('view', $commodity);

        $commodity->load(['toleranceProfiles' => fn ($q) => $q->with(['loadPort', 'dischargePort'])->orderBy('scope')->orderBy('id')]);

        return view('commodities.show', [
            'commodity' => $commodity,
            'scopes' => collect(ToleranceScope::cases())->mapWithKeys(fn (ToleranceScope $s) => [$s->value => $s->label()])->all(),
            'ports' => Port::query()->where('is_active', true)->orderBy('name')->limit(500)->get()->mapWithKeys(fn (Port $p) => [$p->ulid => $p->label()])->all(),
            'units' => UnitOfMeasure::options($commodity->primary_measure->dimension()),
        ]);
    }

    public function edit(Commodity $commodity): View
    {
        Gate::authorize('update', $commodity);

        return view('commodities.form', $this->formData($commodity));
    }

    public function update(CommodityRequest $request, Commodity $commodity, SaveCommodity $save): RedirectResponse
    {
        try {
            $save($request->toData(), $commodity);
        } catch (InvalidCargoDefinition $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('commodities.show', $commodity)->with('status', __('cargo.flash.saved'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Commodity $commodity): array
    {
        $units = [];
        foreach (UnitOfMeasure::cases() as $unit) {
            $units[$unit->value] = $unit->dimension()->label().' — '.$unit->label().' ('.$unit->symbol().')';
        }

        return [
            'commodity' => $commodity,
            'typeOptions' => CargoType::options(),
            'measureOptions' => collect(PrimaryMeasure::cases())->mapWithKeys(fn (PrimaryMeasure $m) => [$m->value => $m->label()])->all(),
            'unitOptions' => $units,
        ];
    }
}
