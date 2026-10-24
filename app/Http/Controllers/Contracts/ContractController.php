<?php

declare(strict_types=1);

namespace App\Http\Controllers\Contracts;

use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\Enums\CargoHandling;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\IncotermVariant;
use App\Domain\Contract\Enums\InlandLogistics;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Contract\Exceptions\InvalidContractTerms;
use App\Domain\Intelligence\DTOs\AiAttachment;
use App\Domain\Intelligence\Enums\ProposalStatus;
use App\Domain\Intelligence\Services\AiGateway;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contracts\ContractRequest;
use App\Models\AiProposal;
use App\Models\Commodity;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Document;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class ContractController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Contract::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', Rule::enum(ContractType::class)],
            'status' => ['nullable', Rule::enum(ContractStatus::class)],
        ]);

        $contracts = Contract::query()
            ->with(['counterparty:id,name', 'commodity:id,name'])
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->where(fn ($w) => $w
                ->where('reference', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhereHas('counterparty', fn ($c) => $c->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))))
            ->when($filters['type'] ?? null, fn ($q, string $type) => $q->where('contract_type', $type))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->orderByDesc('contract_date_sort')->orderByDesc('id')
            ->cursorPaginate(25)->withQueryString();
        // Counted after the page is cut: a counted subselect cannot be part of a cursor's sort columns.
        EloquentCollection::make($contracts->items())->loadCount('operations');

        return view('contracts.index', [
            'contracts' => $contracts,
            'filters' => $filters,
            'typeOptions' => ContractType::options(),
            'statusOptions' => $this->options(ContractStatus::cases()),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Contract::class);

        return view('contracts.form', $this->formData(null));
    }

    public function store(ContractRequest $request, SaveContract $save): RedirectResponse
    {
        try {
            $contract = $save($request->toData());
        } catch (InvalidContractTerms $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey, $e->replace)]);
        }

        return redirect()->route('contracts.show', $contract)->with('status', __('contracts.flash.saved'));
    }

    public function show(Contract $contract): View
    {
        Gate::authorize('view', $contract);

        $contract->load([
            'counterparty', 'commodity', 'loadPort', 'dischargePort',
            'operations' => fn ($q) => $q->with(['vessel:id,name'])->orderByDesc('operations.id'),
        ]);
        $documents = $contract->documents()->with('uploadedBy:id,name')->latest('id')
            ->cursorPaginate(10, ['*'], 'documents_cursor')->withQueryString()->fragment('documents');
        EloquentCollection::make($documents->items())->each(fn ($document) => $document->setRelation('documentable', $contract));

        return view('contracts.show', [
            'contract' => $contract,
            'documents' => $documents,
            'linkableOperations' => Operation::query()->open()
                ->when($contract->commodity_id, fn ($q, int $commodityId) => $q->where('commodity_id', $commodityId))
                ->whereNotIn('id', $contract->operations->modelKeys())
                ->orderByDesc('id')->limit(100)->get(['id', 'ulid', 'reference', 'title'])
                ->mapWithKeys(fn (Operation $o) => [$o->ulid => $o->reference.($o->title ? ' · '.$o->title : '')])->all(),
            'aiEnabled' => app(AiGateway::class)->isEnabled(),
            'openProposal' => AiProposal::query()->where('subject_type', $contract->getMorphClass())->where('subject_id', $contract->id)
                ->where('status', ProposalStatus::Pending)->with('fields')->latest('id')->first(),
            'readableDocuments' => $contract->documents()->latest('id')->limit(100)->get()
                ->filter(fn (Document $document) => AiAttachment::supports($document->mime_type))
                ->mapWithKeys(fn (Document $document) => [$document->ulid => $document->title])->all(),
        ]);
    }

    public function edit(Contract $contract): View
    {
        Gate::authorize('update', $contract);

        return view('contracts.form', $this->formData($contract->load(['counterparty', 'commodity', 'loadPort', 'dischargePort'])));
    }

    public function update(ContractRequest $request, Contract $contract, SaveContract $save): RedirectResponse
    {
        try {
            $save($request->toData(), $contract);
        } catch (InvalidContractTerms $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey, $e->replace)]);
        }

        return redirect()->route('contracts.show', $contract)->with('status', __('contracts.flash.saved'));
    }

    public function link(Request $request, Contract $contract, LinkContractToOperation $links): RedirectResponse
    {
        Gate::authorize('link', $contract);
        $validated = $request->validate(['operation' => ['required', 'ulid']]);
        $operation = Operation::query()->where('ulid', $validated['operation'])->firstOrFail();

        try {
            $links->link($this->actor($request), $contract, $operation);
        } catch (InvalidContractTerms $e) {
            return back()->withErrors(['operation' => __($e->translationKey)]);
        }

        return back()->with('status', __('contracts.flash.linked', ['reference' => $operation->reference]));
    }

    public function unlink(Request $request, Contract $contract, Operation $operation, LinkContractToOperation $links): RedirectResponse
    {
        Gate::authorize('link', $contract);
        $links->unlink($this->actor($request), $contract, $operation);

        return back()->with('status', __('contracts.flash.unlinked'));
    }

    /**
     * @param  list<\BackedEnum&object>  $cases
     * @return array<string, string>
     */
    private function options(array $cases): array
    {
        $options = [];
        foreach ($cases as $case) {
            $options[(string) $case->value] = method_exists($case, 'label') ? $case->label() : (string) $case->value;
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Contract $contract): array
    {
        $units = [];
        foreach (UnitOfMeasure::cases() as $unit) {
            $units[$unit->value] = $unit->symbol();
        }

        $rateUnit = UnitOfMeasure::tryFrom((string) $contract?->discharge_rate_unit);

        return [
            'contract' => $contract,
            'dischargeRateValue' => $contract?->discharge_rate_base !== null && $rateUnit !== null
                ? Quantity::fromStorage($contract->discharge_rate_base, $rateUnit->dimension())->in($rateUnit, 3)->strippedOfTrailingZeros()->toString()
                : null,
            'typeOptions' => ContractType::options(),
            'statusOptions' => $this->options(ContractStatus::cases()),
            'incoterms' => $this->options(Incoterm::cases()),
            'inlandLogisticsOptions' => InlandLogistics::options(),
            'incotermVariantOptions' => IncotermVariant::options(),
            'cargoHandlingOptions' => CargoHandling::options(),
            'priceBases' => $this->options(PriceBasis::cases()),
            'laytimeBases' => $this->options(LaytimeBasis::cases()),
            'counterparties' => Counterparty::query()->active()->orderBy('name')->limit(500)->pluck('name', 'ulid')->all(),
            'commodities' => Commodity::query()->active()->orderBy('name')->limit(500)->pluck('name', 'ulid')->all(),
            'ports' => Port::query()->where('is_active', true)->orderBy('name')->limit(500)->get()->mapWithKeys(fn (Port $p) => [$p->ulid => $p->label()])->all(),
            'currencies' => DB::table('currencies')->where('is_active', true)->orderBy('code')->pluck('code', 'code')->all(),
            'units' => $units,
        ];
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
