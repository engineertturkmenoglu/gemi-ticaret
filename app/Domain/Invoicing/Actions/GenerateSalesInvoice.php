<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Actions;

use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Invoicing\DTOs\InvoiceData;
use App\Domain\Invoicing\DTOs\InvoiceLineData;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStage;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Exceptions\InvalidInvoice;
use App\Domain\Invoicing\Services\InvoiceQuantityResolver;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Money\ValueObjects\Money;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * A draft sales invoice from a contract: the quantity comes from the bill of lading (provisional) or the outturn
 * (final) and the value from the contract's fixed price. Formula-priced contracts produce the invoice without a cargo
 * line — the settlement figure is added as a priced adjustment line, so no price is ever invented.
 */
final readonly class GenerateSalesInvoice
{
    public function __construct(
        private ConnectionInterface $db,
        private SaveInvoice $save,
        private SaveInvoiceLine $addLine,
        private InvoiceQuantityResolver $quantities,
        private TenantContext $tenant,
    ) {}

    /**
     * @return array{invoice: Invoice, created: bool, note: string|null}
     */
    public function __invoke(User $actor, Operation $operation, Contract $contract, InvoiceStage $stage): array
    {
        if (! $operation->contracts()->whereKey($contract->id)->exists()) {
            throw new InvalidInvoice('contract', 'invoices.errors.contract_not_linked');
        }

        $existing = Invoice::query()->where('operation_id', $operation->id)->where('contract_id', $contract->id)
            ->where('direction', InvoiceDirection::Receivable)->where('stage', $stage)->where('status', InvoiceStatus::Draft)->first();
        if ($existing !== null) {
            return ['invoice' => $existing, 'created' => false, 'note' => null];
        }

        $basis = $this->quantities->for($operation, $stage);
        if ($basis === null) {
            throw new InvalidInvoice('quantity', 'invoices.errors.no_quantity');
        }

        $unit = UnitOfMeasure::tryFrom((string) $contract->price_unit);
        $price = $contract->unitPrice();
        // Only a fixed price in the quantity's own dimension can be invoiced automatically.
        $fixed = $contract->price_basis === PriceBasis::Fixed && $price !== null && $unit !== null && $unit->dimension() === $basis['quantity']->dimension
            ? ['price' => $price, 'unit' => $unit]
            : null;

        return $this->db->transaction(function () use ($actor, $operation, $contract, $stage, $basis, $fixed): array {
            $invoice = ($this->save)($actor, $operation, new InvoiceData(
                direction: InvoiceDirection::Receivable,
                stage: $stage,
                counterparty: $contract->loadMissing('counterparty')->counterparty,
                number: '',
                issueDate: CarbonImmutable::now('UTC'),
                currency: $fixed !== null ? $fixed['price']->currency : (string) ($contract->price_currency ?? $this->tenant->requireCompany()->reporting_currency),
                contract: $contract,
            ));

            if ($fixed !== null) {
                $price = $fixed['price'];
                $unit = $fixed['unit'];
                $units = $basis['quantity']->in($unit, 6, RoundingMode::HalfUp);
                ($this->addLine)($invoice, new InvoiceLineData(
                    category: CostCategory::Other,
                    description: __('invoices.cargo_line', ['commodity' => $operation->loadMissing('commodity')->commodity->name, 'basis' => __('invoices.bases.'.$basis['basis'])]),
                    amount: Money::of($price->amount->multipliedBy($units), $price->currency, RoundingMode::HalfUp)->toStorage(),
                    quantity: $basis['quantity'],
                    unit: $unit->value,
                    unitPrice: $price->amount->toScale(6, RoundingMode::HalfUp)->toString(),
                    basis: $basis['basis'],
                    sortOrder: 10,
                ));
            }

            return ['invoice' => $invoice->refresh(), 'created' => true, 'note' => $fixed !== null ? null : 'formula_price'];
        });
    }
}
