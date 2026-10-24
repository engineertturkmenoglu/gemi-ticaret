<?php

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Integrations\Actions\SyncExchangeRates;
use App\Domain\Integrations\Contracts\ExchangeRateFeed;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Money\Actions\DeleteExchangeRate;
use App\Domain\Money\Actions\SaveExchangeRate;
use App\Domain\Money\Exceptions\InvalidRate;
use App\Http\Controllers\Controller;
use App\Models\CurrencyRate;
use App\Models\IntegrationCall;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ExchangeRateController extends Controller
{
    public function index(Request $request, TenantContext $tenant, ExchangeRateFeed $feed): View
    {
        Gate::authorize('viewAny', CurrencyRate::class);

        $filters = $request->validate(['pair' => ['nullable', 'string', 'max:7']]);
        $pair = strtoupper($filters['pair'] ?? '');

        return view('finance.rates', [
            'rates' => CurrencyRate::query()
                ->when($pair !== '', function ($q) use ($pair): void {
                    [$base, $quote] = array_pad(explode('/', $pair, 2), 2, '');
                    $q->where('base_currency', $base)->when($quote !== '', fn ($w) => $w->where('quote_currency', $quote));
                })
                ->with('createdBy:id,name')
                ->orderByDesc('rate_date')->orderBy('base_currency')->orderBy('quote_currency')->orderBy('id')
                ->cursorPaginate(50)->withQueryString(),
            'filters' => ['pair' => $pair],
            'reportingCurrency' => $tenant->requireCompany()->reporting_currency,
            'today' => CarbonImmutable::now('UTC')->toDateString(),
            'feed' => $feed->isConfigured() ? $feed->name() : null,
            'canSync' => $request->user()?->can(Permission::IntegrationsManage->value) ?? false,
            'feedCalls' => IntegrationCall::query()->whereNull('company_id')
                ->where('integration', SyncExchangeRates::INTEGRATION)->latest('id')->limit(10)->get(),
        ]);
    }

    /**
     * Fetch a day's published rates now. The scheduler does this daily; this is for when someone cannot wait.
     */
    public function sync(Request $request, SyncExchangeRates $sync): RedirectResponse
    {
        Gate::authorize('sync', CurrencyRate::class);
        $input = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']]);
        $date = isset($input['date']) ? CarbonImmutable::parse($input['date'], 'UTC')->startOfDay() : CarbonImmutable::now('UTC')->startOfDay();

        try {
            $result = $sync($date, $request->user());
        } catch (IntegrationUnavailable $failure) {
            return back()->withErrors(['feed' => __($failure->reasonKey, ['detail' => (string) $failure->detail])]);
        }

        return back()->with('status', __('integrations.rates.synced', ['count' => $result['written'], 'date' => $date->toDateString()]));
    }

    public function store(Request $request, SaveExchangeRate $save): RedirectResponse
    {
        Gate::authorize('create', CurrencyRate::class);

        $input = $request->validate([
            'base_currency' => ['required', 'string', 'size:3'],
            'quote_currency' => ['required', 'string', 'size:3'],
            'rate' => ['required', 'decimal:0,10', 'gt:0'],
            'rate_date' => ['required', 'date_format:Y-m-d'],
            'source' => ['required', 'string', 'max:60'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $save($actor, $input['base_currency'], $input['quote_currency'], (string) $input['rate'],
                (CarbonImmutable::createFromFormat('!Y-m-d', $input['rate_date'], 'UTC') ?: CarbonImmutable::now('UTC'))->startOfDay(),
                $input['source'], $input['notes'] ?? null);
        } catch (InvalidRate $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('settings.exchange-rates.index')->with('status', __('finance.flash.rate_saved'));
    }

    public function destroy(CurrencyRate $rate, DeleteExchangeRate $delete): RedirectResponse
    {
        Gate::authorize('delete', $rate);

        try {
            $delete($rate);
        } catch (InvalidRate $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('settings.exchange-rates.index')->with('status', __('finance.flash.rate_deleted'));
    }
}
