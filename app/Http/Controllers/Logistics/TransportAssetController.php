<?php

declare(strict_types=1);

namespace App\Http\Controllers\Logistics;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Logistics\Actions\SaveTransportAsset;
use App\Domain\Logistics\Enums\AssetKind;
use App\Domain\Logistics\Exceptions\InvalidFleetRecord;
use App\Domain\Logistics\Services\IdentifierNormalizer;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Http\Controllers\Controller;
use App\Models\Counterparty;
use App\Models\TransportAsset;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class TransportAssetController extends Controller
{
    public function index(Request $request, IdentifierNormalizer $normalizer): View
    {
        Gate::authorize('viewAny', TransportAsset::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:40'],
            'kind' => ['nullable', Rule::enum(AssetKind::class)],
            'carrier' => ['nullable', 'ulid'],
        ]);

        return view('logistics.assets.index', [
            'assets' => TransportAsset::query()->active()->with('carrier:id,ulid,name')
                ->when($filters['q'] ?? null, fn ($q, string $term) => $q->where('identifier', 'like', '%'.$normalizer->normalize($term).'%'))
                ->when($filters['kind'] ?? null, fn ($q, string $kind) => $q->where('kind', $kind))
                ->when($filters['carrier'] ?? null, fn ($q, string $carrier) => $q->whereHas('carrier', fn ($c) => $c->where('ulid', $carrier)))
                ->orderBy('identifier')->orderBy('id')->cursorPaginate(15)->withQueryString(),
            'filters' => $filters,
            'kinds' => AssetKind::options(),
            'carriers' => $this->carriers(),
        ]);
    }

    public function create(TenantContext $tenant): View
    {
        Gate::authorize('create', TransportAsset::class);

        return view('logistics.assets.form', $this->formData(null, $tenant));
    }

    public function store(Request $request, SaveTransportAsset $save, TenantContext $tenant): RedirectResponse
    {
        Gate::authorize('create', TransportAsset::class);

        return $this->save($request, $save, $tenant, null);
    }

    public function edit(TransportAsset $asset, TenantContext $tenant): View
    {
        Gate::authorize('update', $asset);

        return view('logistics.assets.form', $this->formData($asset->load('carrier'), $tenant));
    }

    public function update(Request $request, TransportAsset $asset, SaveTransportAsset $save, TenantContext $tenant): RedirectResponse
    {
        Gate::authorize('update', $asset);

        return $this->save($request, $save, $tenant, $asset);
    }

    private function save(Request $request, SaveTransportAsset $save, TenantContext $tenant, ?TransportAsset $asset): RedirectResponse
    {
        $massUnits = array_map(fn (UnitOfMeasure $u) => $u->value, UnitOfMeasure::forDimension(Dimension::Mass));
        $validated = $request->validate([
            'kind' => ['required', Rule::enum(AssetKind::class)],
            'identifier' => ['required', 'string', 'max:40'],
            'carrier' => ['nullable', 'ulid', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && ! Counterparty::query()->where('ulid', $value)->exists()) {
                    $fail(__('validation.exists', ['attribute' => __('logistics.fields.carrier')]));
                }
            }],
            'capacity' => ['nullable', 'decimal:0,3', 'gt:0'],
            'tare' => ['nullable', 'decimal:0,3', 'gt:0'],
            'unit' => ['required', Rule::in($massUnits)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $unit = UnitOfMeasure::from($validated['unit']);
        $carrier = isset($validated['carrier']) ? Counterparty::query()->where('ulid', $validated['carrier'])->firstOrFail() : null;

        try {
            $save(
                AssetKind::from($validated['kind']),
                $validated['identifier'],
                $carrier,
                isset($validated['capacity']) ? Quantity::of((string) $validated['capacity'], $unit) : null,
                isset($validated['tare']) ? Quantity::of((string) $validated['tare'], $unit) : null,
                $validated['notes'] ?? null,
                $asset,
            );
        } catch (InvalidFleetRecord $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('logistics.assets.index')->with('status', __('logistics.flash.asset_saved'));
    }

    /**
     * @return array<string, string>
     */
    private function carriers(): array
    {
        return Counterparty::query()->active()->ofType(CounterpartyType::Carrier)->orderBy('name')->limit(500)->pluck('name', 'ulid')->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?TransportAsset $asset, TenantContext $tenant): array
    {
        $unit = $tenant->requireCompany()->mass_unit;
        $show = fn (?string $kg): ?string => $kg !== null ? Quantity::fromStorage($kg, Dimension::Mass)->in($unit, 3)->strippedOfTrailingZeros()->toString() : null;

        return [
            'asset' => $asset,
            'kinds' => AssetKind::options(),
            'carriers' => $this->carriers(),
            'units' => UnitOfMeasure::options(Dimension::Mass),
            'unit' => $unit->value,
            'capacity' => $show($asset?->capacity_kg),
            'tare' => $show($asset?->tare_kg),
        ];
    }
}
