<?php

declare(strict_types=1);

namespace App\Http\Controllers\Finance;

use App\Domain\Finance\Actions\SaveCost;
use App\Domain\Finance\Actions\SyncDerivedCosts;
use App\Domain\Finance\DTOs\CostData;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Finance\Exceptions\InvalidFinanceRecord;
use App\Domain\Finance\Services\CostResponsibility;
use App\Domain\Finance\Services\OperationCostSummary;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\Services\TransactionRate;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Cost;
use App\Models\Counterparty;
use App\Models\Document;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class CostController extends Controller
{
    public function index(Operation $operation, OperationCostSummary $summary, TenantContext $tenant, TransactionRate $rates, CostResponsibility $responsibility): View
    {
        Gate::authorize('view', [Cost::class, $operation]);

        return view('finance.costs', [
            // Who pays what under the contracts, against the costs recorded here.
            'responsibility' => $responsibility->for($operation),
            'operation' => $operation->loadMissing(['vessel', 'commodity']),
            ...$summary->for($operation, $tenant->requireCompany()->reporting_currency),
            'categories' => CostCategory::options(),
            'statuses' => collect(CostStatus::cases())->mapWithKeys(fn (CostStatus $s) => [$s->value => $s->label()])->all(),
            'counterparties' => Counterparty::query()->active()->orderBy('name')->limit(300)->pluck('name', 'ulid')->all(),
            'contracts' => $operation->contracts()->pluck('reference', 'contracts.ulid')->all(),
            'documents' => $operation->documents()->latest('id')->limit(100)->pluck('title', 'ulid')->all(),
            'units' => UnitOfMeasure::options($operation->commodity->primary_measure->dimension()),
            'today' => CarbonImmutable::now('UTC')->toDateString(),
            // What the table holds today, offered as the starting point a person may overwrite.
            'suggestedRates' => $this->suggestedRates($rates, $tenant->requireCompany()->reporting_currency),
        ]);
    }

    public function store(Request $request, Operation $operation, SaveCost $save): RedirectResponse
    {
        Gate::authorize('manage', [Cost::class, $operation]);

        $input = $request->validate([
            'category' => ['required', Rule::enum(CostCategory::class)],
            'status' => ['required', Rule::enum(CostStatus::class)],
            'description' => ['required', 'string', 'min:3', 'max:200'],
            'amount' => ['required', 'decimal:0,4', 'gt:0'],
            'currency' => ['required', 'string', 'size:3'],
            'incurred_on' => ['required', 'date_format:Y-m-d'],
            'counterparty' => ['nullable', 'ulid'],
            'contract' => ['nullable', 'ulid'],
            'document' => ['nullable', 'ulid'],
            'quantity' => ['nullable', 'decimal:0,6', 'gt:0'],
            'quantity_unit' => ['nullable', 'required_with:quantity', Rule::enum(UnitOfMeasure::class)],
            'unit_rate' => ['nullable', 'decimal:0,4', 'gt:0'],
            // The rate this cost is booked at; left empty, the rate stored for that day is used.
            'exchange_rate' => ['nullable', 'decimal:0,10', 'gt:0'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $save($actor, $operation, new CostData(
                category: CostCategory::from($input['category']),
                status: CostStatus::from($input['status']),
                description: $input['description'],
                amount: (string) $input['amount'],
                currency: $input['currency'],
                incurredOn: (CarbonImmutable::createFromFormat('!Y-m-d', $input['incurred_on'], 'UTC') ?: CarbonImmutable::now('UTC')),
                counterparty: isset($input['counterparty']) ? Counterparty::query()->where('ulid', $input['counterparty'])->first() : null,
                contract: isset($input['contract']) ? Contract::query()->where('ulid', $input['contract'])->first() : null,
                document: isset($input['document']) ? Document::query()->where('ulid', $input['document'])->first() : null,
                quantity: isset($input['quantity']) ? Quantity::of((string) $input['quantity'], UnitOfMeasure::from((string) $input['quantity_unit'])) : null,
                unitRate: $input['unit_rate'] ?? null,
                unit: isset($input['quantity_unit']) ? (string) $input['quantity_unit'] : null,
                exchangeRate: $input['exchange_rate'] ?? null,
            ));
        } catch (InvalidFinanceRecord $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.costs.index', $operation)->with('status', __('finance.flash.cost_saved'));
    }

    /**
     * The stored rate of today for each currency the company has actually used, so the form can show
     * what it would fall back to before anybody types anything.
     *
     * @return array<string, string>
     */
    private function suggestedRates(TransactionRate $rates, string $reporting): array
    {
        $today = CarbonImmutable::now('UTC');
        $suggested = [];

        foreach (Cost::query()->distinct()->pluck('currency') as $currency) {
            $rate = $rates->suggest((string) $currency, $reporting, $today);
            if ($rate !== null) {
                $suggested[(string) $currency] = rtrim(rtrim($rate->rate->toScale(6, RoundingMode::HalfUp)->__toString(), '0'), '.')
                    .' ('.$rate->source.' · '.$rate->date->isoFormat('D MMM').')';
            }
        }

        return $suggested;
    }

    public function sync(Request $request, Operation $operation, SyncDerivedCosts $sync): RedirectResponse
    {
        Gate::authorize('manage', [Cost::class, $operation]);

        /** @var User $actor */
        $actor = $request->user();
        $counts = $sync($actor, $operation);

        return redirect()->route('operations.costs.index', $operation)->with('status', __('finance.flash.costs_synced', $counts));
    }

    public function destroy(Cost $cost): RedirectResponse
    {
        Gate::authorize('delete', $cost);
        $operation = $cost->loadMissing('operation')->operation;

        if ($cost->source->isDerived()) {
            return back()->withErrors(['cost' => __('finance.errors.derived_cost')]);
        }
        $cost->delete();

        return redirect()->route('operations.costs.index', $operation)->with('status', __('finance.flash.cost_deleted'));
    }
}
