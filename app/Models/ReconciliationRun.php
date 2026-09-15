<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stored ReconciliationResult: the figures an operation reconciled to at a point in time, with the
 * hash of its inputs and the result fingerprint. Never updated; a new calculation is a new run.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property ReconciliationStrategyKey $strategy
 * @property string $engine_version
 * @property ReconciliationStage $stage
 * @property string $input_hash
 * @property string $fingerprint
 * @property Dimension $dimension
 * @property string $reference_base
 * @property string $variance_base
 * @property string $variance_pct
 * @property bool|null $within_tolerance
 * @property string|null $exposure_amount
 * @property string|null $exposure_currency
 * @property DataConfidence $confidence
 * @property array<string, mixed> $result
 * @property int|null $run_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property-read Operation $operation
 * @property-read User|null $runBy
 */
class ReconciliationRun extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'strategy' => ReconciliationStrategyKey::class,
            'stage' => ReconciliationStage::class,
            'dimension' => Dimension::class,
            'confidence' => DataConfidence::class,
            'reference_base' => 'decimal:3',
            'variance_base' => 'decimal:3',
            'variance_pct' => 'decimal:4',
            'within_tolerance' => 'boolean',
            'exposure_amount' => 'decimal:4',
            'result' => 'array',
        ];
    }

    public function variance(): Quantity
    {
        return Quantity::fromStorage($this->variance_base, $this->dimension);
    }

    public function exposure(): ?Money
    {
        return $this->exposure_amount !== null && $this->exposure_currency !== null ? Money::of($this->exposure_amount, $this->exposure_currency) : null;
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function runBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'run_by_user_id');
    }
}
