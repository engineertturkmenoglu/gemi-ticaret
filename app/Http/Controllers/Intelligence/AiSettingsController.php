<?php

declare(strict_types=1);

namespace App\Http\Controllers\Intelligence;

use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Enums\AiStatus;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\Services\AiGateway;
use App\Http\Controllers\Controller;
use App\Models\AiInteraction;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

final class AiSettingsController extends Controller
{
    public function index(AiGateway $gateway): View
    {
        Gate::authorize('viewAny', AiInteraction::class);

        $since = $gateway->monthStart();
        $budget = BigDecimal::of((string) config('cargoflow.ai.monthly_budget_usd', '0'));
        $interactions = AiInteraction::query()->with('user:id,name')->latest('id')->cursorPaginate(25);
        $monthly = AiInteraction::query()->since($since)->get();

        return view('settings.ai', [
            'enabled' => $gateway->isEnabled(),
            'provider' => $gateway->provider(),
            'budget' => $budget->isPositive() ? $budget->toScale(2, RoundingMode::HalfUp)->toString() : null,
            'spent' => $gateway->spentThisMonth()->toScale(2, RoundingMode::HalfUp)->toString(),
            'since' => $since,
            'interactions' => $interactions,
            'byPurpose' => $monthly->groupBy(fn (AiInteraction $row) => $row->purpose->value)
                ->map(fn ($rows) => [
                    'purpose' => $rows->first()?->purpose,
                    'calls' => $rows->count(),
                    'failed' => $rows->where('status', '!=', AiStatus::Succeeded)->count(),
                    'tokens' => $rows->sum(fn (AiInteraction $row) => $row->tokens()),
                    'cost' => $rows->reduce(fn (BigDecimal $carry, AiInteraction $row) => $carry->plus($row->cost()), BigDecimal::zero())->toScale(4, RoundingMode::HalfUp)->toString(),
                ])->values()->all(),
        ]);
    }

    /**
     * A round trip to the provider that touches no tenant data, so an administrator can tell
     * "switched off" from "misconfigured" without guessing.
     */
    public function test(AiGateway $gateway): RedirectResponse
    {
        Gate::authorize('create', AiInteraction::class);

        try {
            $answer = $gateway->ask(Auth::user(), new AiPrompt(
                purpose: AiPurpose::ConnectionTest,
                version: 'connection-test@1',
                system: 'You are being checked for connectivity by a cargo operations system. Answer with exactly the word OK.',
                user: 'Reply with OK.',
                maxTokens: 16,
            ));
        } catch (AiUnavailable $failure) {
            return back()->withErrors(['ai' => __($failure->reasonKey, ['detail' => (string) $failure->detail])]);
        }

        return back()->with('status', __('ai.flash.tested', [
            'model' => $answer->interaction->model,
            'answer' => mb_substr($answer->text, 0, 60),
            'ms' => $answer->interaction->latency_ms,
        ]));
    }
}
