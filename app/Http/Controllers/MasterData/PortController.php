<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\PortRequest;
use App\Models\Port;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\Intl\Countries;

final class PortController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Port::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', 'string', Rule::in(Countries::getCountryCodes())],
            'scope' => ['nullable', Rule::in(['global', 'company'])],
        ]);

        $ports = Port::query()
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->search($term))
            ->when($filters['country'] ?? null, fn ($q, string $country) => $q->where('country_code', $country))
            ->when(($filters['scope'] ?? null) === 'global', fn ($q) => $q->whereNull('company_id'))
            ->when(($filters['scope'] ?? null) === 'company', fn ($q) => $q->whereNotNull('company_id'))
            ->orderBy('name')
            ->orderBy('id')
            ->cursorPaginate(15)
            ->withQueryString();

        return view('ports.index', [
            'ports' => $ports,
            'filters' => $filters,
            'countries' => Countries::getNames(app()->getLocale()),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Port::class);

        return view('ports.form', $this->formData(null));
    }

    public function store(PortRequest $request): RedirectResponse
    {
        $port = new Port;
        $port->fill($request->attributesForPort())->save();

        return redirect()->route('ports.show', $port)->with('status', __('ports.flash.saved'));
    }

    public function show(Port $port): View
    {
        Gate::authorize('view', $port);

        return view('ports.show', [
            'port' => $port,
            'countryName' => Countries::exists($port->country_code) ? Countries::getName($port->country_code, app()->getLocale()) : $port->country_code,
            'localTime' => now()->setTimezone($port->zone()),
        ]);
    }

    public function edit(Port $port): View
    {
        Gate::authorize('update', $port);

        return view('ports.form', $this->formData($port));
    }

    public function update(PortRequest $request, Port $port): RedirectResponse
    {
        $port->fill($request->attributesForPort())->save();

        return redirect()->route('ports.show', $port)->with('status', __('ports.flash.saved'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Port $port): array
    {
        return [
            'port' => $port,
            'countries' => Countries::getNames(app()->getLocale()),
            'timezones' => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()),
        ];
    }
}
