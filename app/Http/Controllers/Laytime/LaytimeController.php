<?php

declare(strict_types=1);

namespace App\Http\Controllers\Laytime;

use App\Domain\Laytime\Actions\AddLaytimeOverride;
use App\Domain\Laytime\Actions\RevokeLaytimeOverride;
use App\Domain\Laytime\Actions\SaveLaytimeCalculation;
use App\Domain\Laytime\Enums\LaytimeOverrideField;
use App\Domain\Laytime\Exceptions\InvalidLaytime;
use App\Domain\Laytime\Exceptions\InvalidLaytimeOverride;
use App\Domain\Laytime\Exceptions\LaytimeNotPossible;
use App\Domain\Laytime\Services\LaytimeWorkbench;
use App\Domain\Sof\Enums\PortSide;
use App\Http\Controllers\Controller;
use App\Models\LaytimeCalculation;
use App\Models\LaytimeOverride;
use App\Models\Operation;
use App\Models\SofEvent;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class LaytimeController extends Controller
{
    public function show(Operation $operation, LaytimeWorkbench $workbench, TenantContext $tenant): View
    {
        Gate::authorize('view', [LaytimeCalculation::class, $operation]);
        $operation->loadMissing(['vessel', 'dischargePort', 'loadPort']);

        return view('laytime.show', [
            'operation' => $operation,
            'reportingCurrency' => $tenant->requireCompany()->reporting_currency,
            'side' => PortSide::Discharge,
            ...$workbench->for($operation, PortSide::Discharge),
            'history' => LaytimeCalculation::query()->where('operation_id', $operation->id)->with('calculatedBy:id,name')->latest('id')->limit(10)->get(),
            'overrideLog' => LaytimeOverride::query()->where('operation_id', $operation->id)->with(['createdBy:id,name', 'revokedBy:id,name', 'sofEvent.type'])->latest('id')->get(),
        ]);
    }

    public function calculate(Request $request, Operation $operation, SaveLaytimeCalculation $save): RedirectResponse
    {
        Gate::authorize('calculate', [LaytimeCalculation::class, $operation]);

        // The rate the demurrage is valued at, chosen when the calculation is closed.
        $input = $request->validate(['exchange_rate' => ['nullable', 'decimal:0,10', 'gt:0']]);

        try {
            ['created' => $created] = $save($this->actor($request), $operation, PortSide::Discharge, $input['exchange_rate'] ?? null);
        } catch (LaytimeNotPossible) {
            return back()->withErrors(['laytime' => __('laytime.errors.not_possible')]);
        } catch (InvalidLaytime $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.laytime.show', $operation)->with('status', __($created ? 'laytime.flash.saved' : 'laytime.flash.unchanged'));
    }

    public function override(Request $request, Operation $operation, AddLaytimeOverride $add): RedirectResponse
    {
        Gate::authorize('override', [LaytimeCalculation::class, $operation]);

        $input = $request->validate([
            'field' => ['required', Rule::enum(LaytimeOverrideField::class)],
            'at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'from' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'to' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'hours' => ['nullable', 'string', 'max:10'],
            'effect' => ['nullable', 'string', 'max:10'],
            'label' => ['nullable', 'string', 'max:100'],
            'sof_event' => ['nullable', 'ulid'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        // Times are entered in the port's local time.
        $zone = $operation->portFor(PortSide::Discharge)->zone();
        $local = fn (?string $value): ?string => $value !== null ? (CarbonImmutable::createFromFormat('Y-m-d\TH:i', $value, $zone) ?: null)?->utc()->toIso8601ZuluString() : null;
        $event = isset($input['sof_event']) ? SofEvent::query()->where('ulid', $input['sof_event'])->first() : null;

        try {
            $add($this->actor($request), $operation, PortSide::Discharge, LaytimeOverrideField::from($input['field']), [
                'at' => $local($input['at'] ?? null), 'from' => $local($input['from'] ?? null), 'to' => $local($input['to'] ?? null),
                'hours' => $input['hours'] ?? null, 'effect' => $input['effect'] ?? null, 'label' => $input['label'] ?? null,
            ], $input['reason'], $event);
        } catch (InvalidLaytimeOverride $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.laytime.show', $operation)->with('status', __('laytime.flash.override_added'));
    }

    public function revoke(Request $request, LaytimeOverride $override, RevokeLaytimeOverride $revoke): RedirectResponse
    {
        $operation = Operation::query()->findOrFail($override->operation_id);
        Gate::authorize('override', [LaytimeCalculation::class, $operation]);
        $input = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        try {
            $revoke($this->actor($request), $override, $input['reason']);
        } catch (InvalidLaytimeOverride $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.laytime.show', $operation)->with('status', __('laytime.flash.override_revoked'));
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
