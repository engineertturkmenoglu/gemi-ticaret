<?php

declare(strict_types=1);

namespace App\Http\Controllers\Logistics;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Logistics\Actions\AnonymizeDriver;
use App\Domain\Logistics\Actions\SaveDriver;
use App\Domain\Logistics\Exceptions\InvalidFleetRecord;
use App\Http\Controllers\Controller;
use App\Models\Counterparty;
use App\Models\Driver;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class DriverController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Driver::class);

        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        return view('logistics.drivers.index', [
            'drivers' => Driver::query()->whereNull('archived_at')->with('carrier:id,ulid,name')
                ->when($filters['q'] ?? null, fn ($q, string $term) => $q->where(fn ($w) => $w
                    ->where('full_name', 'like', '%'.addcslashes($term, '%_\\').'%')
                    ->orWhere('national_id_last4', $term)))
                ->orderBy('is_anonymized')->orderBy('full_name')->orderBy('id')->cursorPaginate(15)->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Driver::class);

        return view('logistics.drivers.form', ['driver' => null, 'carriers' => $this->carriers()]);
    }

    public function store(Request $request, SaveDriver $save): RedirectResponse
    {
        Gate::authorize('create', Driver::class);

        return $this->save($request, $save, null);
    }

    public function edit(Driver $driver): View
    {
        Gate::authorize('update', $driver);

        return view('logistics.drivers.form', ['driver' => $driver->load('carrier'), 'carriers' => $this->carriers()]);
    }

    public function update(Request $request, Driver $driver, SaveDriver $save): RedirectResponse
    {
        Gate::authorize('update', $driver);

        return $this->save($request, $save, $driver);
    }

    public function anonymize(Driver $driver, AnonymizeDriver $anonymize): RedirectResponse
    {
        Gate::authorize('update', $driver);
        $anonymize($driver);

        return redirect()->route('logistics.drivers.index')->with('status', __('logistics.flash.driver_anonymized'));
    }

    private function save(Request $request, SaveDriver $save, ?Driver $driver): RedirectResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'carrier' => ['nullable', 'ulid', function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && ! Counterparty::query()->where('ulid', $value)->exists()) {
                    $fail(__('validation.exists', ['attribute' => __('logistics.fields.carrier')]));
                }
            }],
            'phone' => ['nullable', 'string', 'max:50'],
            'license_number' => ['nullable', 'string', 'max:50'],
            'national_id' => ['nullable', 'string', 'max:30'],
        ]);

        try {
            $save(
                trim($validated['full_name']),
                isset($validated['carrier']) ? Counterparty::query()->where('ulid', $validated['carrier'])->firstOrFail() : null,
                $validated['phone'] ?? null,
                $validated['license_number'] ?? null,
                isset($validated['national_id']) && $validated['national_id'] !== '' ? $validated['national_id'] : null,
                $driver,
            );
        } catch (InvalidFleetRecord $e) {
            return back()->withInput($request->except('national_id'))->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('logistics.drivers.index')->with('status', __('logistics.flash.driver_saved'));
    }

    /**
     * @return array<string, string>
     */
    private function carriers(): array
    {
        return Counterparty::query()->active()->ofType(CounterpartyType::Carrier)->orderBy('name')->limit(500)->pluck('name', 'ulid')->all();
    }
}
