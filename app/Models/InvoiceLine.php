<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One billed line. `basis` records where a generated figure came from (e.g. bl_quantity, outturn, tariff).
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $invoice_id
 * @property int $sort_order
 * @property CostCategory $category
 * @property string $description
 * @property Dimension|null $dimension
 * @property string|null $quantity_base
 * @property string|null $unit
 * @property string|null $unit_price
 * @property string $amount
 * @property string|null $basis
 * @property-read Invoice $invoice
 */
class InvoiceLine extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => CostCategory::class,
            'dimension' => Dimension::class,
            'quantity_base' => 'decimal:3',
            'unit_price' => 'decimal:6',
            'amount' => 'decimal:4',
        ];
    }

    public function money(): Money
    {
        return Money::of($this->amount, $this->invoice->currency);
    }

    public function quantity(): ?Quantity
    {
        return $this->quantity_base !== null && $this->dimension !== null ? Quantity::fromStorage($this->quantity_base, $this->dimension) : null;
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
