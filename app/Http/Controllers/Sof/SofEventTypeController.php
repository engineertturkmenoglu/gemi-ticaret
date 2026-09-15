<?php

declare(strict_types=1);

namespace App\Http\Controllers\Sof;

use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Domain\Sof\Actions\SaveCustomSofEventType;
use App\Domain\Sof\Enums\SofCategory;
use App\Domain\Sof\Exceptions\InvalidSofEvent;
use App\Http\Controllers\Controller;
use App\Models\SofEventType;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class SofEventTypeController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', SofEventType::class);

        $types = SofEventType::query()->orderBy('sort_order')->orderBy('id')->get();

        return view('sof.types', [
            'systemTypes' => $types->filter(fn (SofEventType $t) => $t->isGlobal())->values(),
            'customTypes' => $types->reject(fn (SofEventType $t) => $t->isGlobal())->values(),
            'categories' => SofCategory::options(),
        ]);
    }

    public function store(Request $request, SaveCustomSofEventType $save): RedirectResponse
    {
        Gate::authorize('create', SofEventType::class);

        return $this->save($request, $save, null);
    }

    public function update(Request $request, SofEventType $type, SaveCustomSofEventType $save): RedirectResponse
    {
        Gate::authorize('update', $type);

        return $this->save($request, $save, $type);
    }

    private function save(Request $request, SaveCustomSofEventType $save, ?SofEventType $type): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', Rule::enum(SofCategory::class)],
            'is_period' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'laytime_effect' => ['nullable', Rule::enum(LaytimeEffect::class)],
        ]);

        try {
            $save($validated['name'], SofCategory::from($validated['category']), $request->boolean('is_period'), $type === null || $request->boolean('is_active'), $type, LaytimeEffect::tryFrom((string) ($validated['laytime_effect'] ?? '')) ?? LaytimeEffect::Counts);
        } catch (InvalidSofEvent $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('settings.sof-event-types.index')->with('status', __('sof.flash.type_saved'));
    }
}
