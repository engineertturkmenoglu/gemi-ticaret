<?php

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Finance\Actions\SaveCarrierRate;
use App\Domain\Finance\DTOs\CarrierRateData;
use App\Domain\Finance\Enums\RateBasis;
use App\Domain\Finance\Exceptions\InvalidFinanceRecord;
use App\Domain\Reconciliation\Enums\TransportMode;
use App\Http\Controllers\Controller;
use App\Models\CarrierRate;
use App\Models\Commodity;
use App\Models\Counterparty;
use App\Models\Port;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class CarrierRateController extends Controller
{
    public function index(TenantContext $tenant): View
    {
        Gate::authorize('viewAny', CarrierRate::class);

        return view('finance.carrier-rates', [
            'rates' => CarrierRate::query()->with(['carrier:id,name', 'commodity:id,name', 'loadPort:id,name', 'dischargePort:id,name'])
                ->orderBy('carrier_id')->orderByDesc('valid_from')->orderByDesc('id')->cursorPaginate(50),
            'carriers' => Counterparty::query()->active()->ofType(CounterpartyType::Carrier)->orderBy('name')->pluck('name', 'ulid')->all(),
            'commodities' => Commodity::query()->orderBy('name')->pluck('name', 'ulid')->all(),
            'ports' => Port::query()->orderBy('name')->limit(300)->pluck('name', 'ulid')->all(),
            'modes' => collect(TransportMode::cases())->mapWithKeys(fn (TransportMode $m) => [$m->value => $m->label()])->all(),
            'bases' => collect(RateBasis::cases())->mapWithKeys(fn (RateBasis $b) => [$b->value => $b->label()])->all(),
            'currency' => $tenant->requireCompany()->reporting_currency,
            'today' => CarbonImmutable::now('UTC')->toDateString(),
        ]);
    }

    public function store(Request $request, SaveCarrierRate $save): RedirectResponse
    {
        Gate::authorize('create', CarrierRate::class);

        $input = $request->validate([
            'carrier' => ['required', 'ulid'],
            'mode' => ['required', Rule::enum(TransportMode::class)],
            'basis' => ['required', Rule::enum(RateBasis::class)],
            'amount' => ['required', 'decimal:0,4', 'gt:0'],
            'currency' => ['required', 'string', 'size:3'],
            'minimum_charge' => ['nullable', 'decimal:0,4', 'gte:0'],
            'valid_from' => ['required', 'date_format:Y-m-d'],
            'valid_to' => ['nullable', 'date_format:Y-m-d'],
            'commodity' => ['nullable', 'ulid'],
            'load_port' => ['nullable', 'ulid'],
            'discharge_port' => ['nullable', 'ulid'],
            'destination' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $carrier = Counterparty::query()->where('ulid', $input['carrier'])->first();
        if ($carrier === null) {
            return back()->withInput()->withErrors(['carrier' => __('validation.exists', ['attribute' => __('finance.fields.carrier')])]);
        }
        $date = fn (?string $value): ?CarbonImmutable => $value !== null ? (CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC') ?: null) : null;

        /** @var User $actor */
        $actor = $request->user();

        try {
            $save($actor, new CarrierRateData(
                carrier: $carrier,
                mode: TransportMode::from($input['mode']),
                basis: RateBasis::from($input['basis']),
                amount: (string) $input['amount'],
                currency: $input['currency'],
                validFrom: $date($input['valid_from']) ?? CarbonImmutable::now('UTC'),
                validTo: $date($input['valid_to'] ?? null),
                commodity: isset($input['commodity']) ? Commodity::query()->where('ulid', $input['commodity'])->first() : null,
                loadPort: isset($input['load_port']) ? Port::query()->where('ulid', $input['load_port'])->first() : null,
                dischargePort: isset($input['discharge_port']) ? Port::query()->where('ulid', $input['discharge_port'])->first() : null,
                destination: $input['destination'] ?? null,
                minimumCharge: $input['minimum_charge'] ?? null,
                notes: $input['notes'] ?? null,
            ));
        } catch (InvalidFinanceRecord $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('logistics.carrier-rates.index')->with('status', __('finance.flash.rate_saved'));
    }

    public function destroy(CarrierRate $rate): RedirectResponse
    {
        Gate::authorize('delete', $rate);
        $rate->delete();

        return redirect()->route('logistics.carrier-rates.index')->with('status', __('finance.flash.carrier_rate_deleted'));
    }
}
