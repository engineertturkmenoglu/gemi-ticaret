<?php

declare(strict_types=1);

namespace App\Http\Controllers\Invoicing;

use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Invoicing\Actions\DeleteInvoiceLine;
use App\Domain\Invoicing\Actions\GenerateSalesInvoice;
use App\Domain\Invoicing\Actions\SaveInvoice;
use App\Domain\Invoicing\Actions\SaveInvoiceLine;
use App\Domain\Invoicing\Actions\TransitionInvoice;
use App\Domain\Invoicing\DTOs\InvoiceData;
use App\Domain\Invoicing\DTOs\InvoiceLineData;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStage;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Exceptions\InvalidInvoice;
use App\Domain\Invoicing\Services\InvoiceReconciliation;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Http\Controllers\Controller;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Invoice::class);

        $filters = $request->validate([
            'direction' => ['nullable', Rule::enum(InvoiceDirection::class)],
            'status' => ['nullable', Rule::enum(InvoiceStatus::class)],
            'operation' => ['nullable', 'ulid'],
        ]);
        $operation = isset($filters['operation']) ? Operation::query()->where('ulid', $filters['operation'])->first() : null;

        return view('invoices.index', [
            'invoices' => Invoice::query()
                ->when($filters['direction'] ?? null, fn ($q, string $d) => $q->where('direction', $d))
                ->when($filters['status'] ?? null, fn ($q, string $s) => $q->where('status', $s))
                ->when($operation, fn ($q, Operation $o) => $q->where('operation_id', $o->id))
                ->with(['operation:id,ulid,reference', 'counterparty:id,name'])
                ->latest('id')->cursorPaginate(30)->withQueryString(),
            'filters' => $filters,
            'operation' => $operation,
            'operations' => Operation::query()->orderByDesc('id')->limit(100)->pluck('reference', 'ulid')->all(),
            'contracts' => $operation?->contracts()->pluck('reference', 'contracts.ulid')->all() ?? [],
            'counterparties' => Counterparty::query()->active()->orderBy('name')->limit(300)->pluck('name', 'ulid')->all(),
            'today' => CarbonImmutable::now('UTC')->toDateString(),
            'currency' => app(TenantContext::class)->requireCompany()->reporting_currency,
        ]);
    }

    public function show(Invoice $invoice, TenantContext $tenant, InvoiceReconciliation $reconciliation): View
    {
        Gate::authorize('view', $invoice);

        return view('invoices.show', [
            'invoice' => $invoice->loadMissing(['operation.commodity', 'counterparty', 'contract', 'lines', 'document']),
            'categories' => CostCategory::options(),
            'units' => UnitOfMeasure::options($invoice->operation->commodity->primary_measure->dimension()),
            'documents' => $invoice->operation->documents()->latest('id')->limit(100)->pluck('title', 'ulid')->all(),
            'currency' => $tenant->requireCompany()->reporting_currency,
            'check' => $reconciliation->for($invoice),
        ]);
    }

    public function store(Request $request, Operation $operation, SaveInvoice $save): RedirectResponse
    {
        Gate::authorize('create', [Invoice::class, $operation]);

        $input = $request->validate([
            'direction' => ['required', Rule::enum(InvoiceDirection::class)],
            'stage' => ['required', Rule::enum(InvoiceStage::class)],
            'counterparty' => ['required', 'ulid'],
            'number' => ['nullable', 'string', 'max:60'],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'currency' => ['required', 'string', 'size:3'],
            'tax_amount' => ['nullable', 'decimal:0,4', 'gte:0'],
            'contract' => ['nullable', 'ulid'],
            'document' => ['nullable', 'ulid'],
            'notes' => ['nullable', 'string', 'max:2000'],
            // The rate this invoice is booked at; left empty, the rate stored for its date is used.
            'exchange_rate' => ['nullable', 'decimal:0,10', 'gt:0'],
        ]);

        $counterparty = Counterparty::query()->where('ulid', $input['counterparty'])->first();
        if ($counterparty === null) {
            return back()->withInput()->withErrors(['counterparty' => __('validation.exists', ['attribute' => __('invoices.fields.counterparty')])]);
        }
        $date = fn (?string $value): ?CarbonImmutable => $value !== null ? (CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC') ?: null) : null;

        try {
            $invoice = $save($this->actor($request), $operation, new InvoiceData(
                direction: InvoiceDirection::from($input['direction']),
                stage: InvoiceStage::from($input['stage']),
                counterparty: $counterparty,
                number: (string) ($input['number'] ?? ''),
                issueDate: $date($input['issue_date']) ?? CarbonImmutable::now('UTC'),
                currency: $input['currency'],
                dueDate: $date($input['due_date'] ?? null),
                contract: isset($input['contract']) ? Contract::query()->where('ulid', $input['contract'])->first() : null,
                document: isset($input['document']) ? Document::query()->where('ulid', $input['document'])->first() : null,
                taxAmount: $input['tax_amount'] ?? null,
                notes: $input['notes'] ?? null,
                exchangeRate: $input['exchange_rate'] ?? null,
            ));
        } catch (InvalidInvoice $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('invoices.show', $invoice)->with('status', __('invoices.flash.saved'));
    }

    public function generate(Request $request, Operation $operation, GenerateSalesInvoice $generate): RedirectResponse
    {
        Gate::authorize('create', [Invoice::class, $operation]);

        $input = $request->validate([
            'contract' => ['required', 'ulid'],
            'stage' => ['required', Rule::enum(InvoiceStage::class)],
        ]);
        $contract = Contract::query()->where('ulid', $input['contract'])->first();
        if ($contract === null) {
            return back()->withErrors(['contract' => __('invoices.errors.contract')]);
        }

        try {
            ['invoice' => $invoice, 'note' => $note] = $generate($this->actor($request), $operation, $contract, InvoiceStage::from($input['stage']));
        } catch (InvalidInvoice $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('status', $note === null ? __('invoices.flash.generated') : __('invoices.flash.generated_without_price'));
    }

    public function storeLine(Request $request, Invoice $invoice, SaveInvoiceLine $save): RedirectResponse
    {
        Gate::authorize('manage', $invoice);

        $input = $request->validate([
            'category' => ['required', Rule::enum(CostCategory::class)],
            'description' => ['required', 'string', 'min:3', 'max:200'],
            'amount' => ['required', 'decimal:0,4'],
            'quantity' => ['nullable', 'decimal:0,6', 'gt:0'],
            'quantity_unit' => ['nullable', 'required_with:quantity', Rule::enum(UnitOfMeasure::class)],
            'unit_price' => ['nullable', 'decimal:0,6'],
        ]);

        try {
            $save($invoice, new InvoiceLineData(
                category: CostCategory::from($input['category']),
                description: $input['description'],
                amount: (string) $input['amount'],
                quantity: isset($input['quantity']) ? Quantity::of((string) $input['quantity'], UnitOfMeasure::from((string) $input['quantity_unit'])) : null,
                unit: $input['quantity_unit'] ?? null,
                unitPrice: $input['unit_price'] ?? null,
            ));
        } catch (InvalidInvoice $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('invoices.show', $invoice)->with('status', __('invoices.flash.line_added'));
    }

    public function destroyLine(InvoiceLine $line, DeleteInvoiceLine $delete): RedirectResponse
    {
        $invoice = $line->loadMissing('invoice')->invoice;
        Gate::authorize('manage', $invoice);

        try {
            $delete($line);
        } catch (InvalidInvoice $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('invoices.show', $invoice)->with('status', __('invoices.flash.line_removed'));
    }

    public function transition(Request $request, Invoice $invoice, TransitionInvoice $transition): RedirectResponse
    {
        $input = $request->validate(['status' => ['required', Rule::enum(InvoiceStatus::class)], 'reason' => ['nullable', 'string', 'max:2000']]);
        $target = InvoiceStatus::from($input['status']);

        // Approving or rejecting a payable invoice is a separate authority from preparing invoices.
        Gate::authorize(in_array($target, [InvoiceStatus::Approved, InvoiceStatus::Rejected], true) ? 'approve' : 'manage', $invoice);

        try {
            $transition($this->actor($request), $invoice, $target, $input['reason'] ?? null);
        } catch (InvalidInvoice $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('invoices.show', $invoice)->with('status', __('invoices.flash.status_changed'));
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
