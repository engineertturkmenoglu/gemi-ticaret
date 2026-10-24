<?php

declare(strict_types=1);

namespace App\Http\Controllers\MasterData;

use App\Domain\Counterparty\Actions\SaveCounterparty;
use App\Domain\Counterparty\Actions\SetCounterpartyArchived;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Integrations\Contracts\SanctionsList;
use App\Http\Controllers\Controller;
use App\Http\Requests\MasterData\CounterpartyRequest;
use App\Models\Counterparty;
use App\Models\SanctionsScreening;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\Intl\Countries;

final class CounterpartyController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Counterparty::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(CounterpartyType::class)],
            'archived' => ['nullable', 'boolean'],
        ]);

        $counterparties = Counterparty::query()
            ->with('typeAssignments')
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->search($term))
            ->when($filters['type'] ?? null, fn ($q, string $type) => $q->ofType(CounterpartyType::from($type)))
            ->when((bool) ($filters['archived'] ?? false), fn ($q) => $q->whereNotNull('archived_at'), fn ($q) => $q->active())
            ->orderBy('name')
            ->orderBy('id')
            ->cursorPaginate(15)
            ->withQueryString();
        // Counted after the page is cut: a counted subselect cannot be part of a cursor's sort columns.
        EloquentCollection::make($counterparties->items())->loadCount('contacts');

        return view('counterparties.index', [
            'counterparties' => $counterparties,
            'filters' => $filters,
            'typeOptions' => CounterpartyType::options(),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Counterparty::class);

        return view('counterparties.form', $this->formData(null));
    }

    public function store(CounterpartyRequest $request, SaveCounterparty $save): RedirectResponse
    {
        $counterparty = $save($this->actor($request), $request->toData());

        return redirect()->route('counterparties.show', $counterparty)->with('status', __('counterparties.flash.created'));
    }

    public function show(Counterparty $counterparty, SanctionsList $list): View
    {
        Gate::authorize('view', $counterparty);

        $counterparty->load(['typeAssignments', 'contacts' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('name')]);

        return view('counterparties.show', [
            'counterparty' => $counterparty,
            'countryName' => $counterparty->country_code !== null && Countries::exists($counterparty->country_code)
                ? Countries::getName($counterparty->country_code, app()->getLocale())
                : null,
            'screening' => SanctionsScreening::query()->where('subject_type', $counterparty->getMorphClass())
                ->where('subject_id', $counterparty->id)->with('clearedBy:id,name')->latest('screened_at')->first(),
            'listConfigured' => $list->isConfigured(),
        ]);
    }

    public function edit(Counterparty $counterparty): View
    {
        Gate::authorize('update', $counterparty);

        return view('counterparties.form', $this->formData($counterparty->load('typeAssignments')));
    }

    public function update(CounterpartyRequest $request, Counterparty $counterparty, SaveCounterparty $save): RedirectResponse
    {
        $save($this->actor($request), $request->toData(), $counterparty);

        return redirect()->route('counterparties.show', $counterparty)->with('status', __('counterparties.flash.updated'));
    }

    public function archive(Counterparty $counterparty, SetCounterpartyArchived $archive): RedirectResponse
    {
        Gate::authorize('update', $counterparty);
        $archive($counterparty, true);

        return redirect()->route('counterparties.show', $counterparty)->with('status', __('counterparties.flash.archived'));
    }

    public function restore(Counterparty $counterparty, SetCounterpartyArchived $archive): RedirectResponse
    {
        Gate::authorize('update', $counterparty);
        $archive($counterparty, false);

        return redirect()->route('counterparties.show', $counterparty)->with('status', __('counterparties.flash.restored'));
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Counterparty $counterparty): array
    {
        return [
            'counterparty' => $counterparty,
            'typeOptions' => CounterpartyType::options(),
            'selectedTypes' => $counterparty?->typeAssignments->map(fn ($t) => $t->type->value)->all() ?? [],
            'countries' => Countries::getNames(app()->getLocale()),
        ];
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
