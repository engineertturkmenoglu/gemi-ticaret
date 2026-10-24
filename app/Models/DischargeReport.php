<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Enums\DischargeReportSource;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The port's own word on how much has come off the ship by a given moment: the agent's or stevedore's shift
 * report, the surveyor's tally, the terminal's figure, the master's. Cumulative, so the latest one is the total
 * so far; a mistaken one is voided with a reason, never edited away.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property int|null $operation_vessel_id
 * @property CarbonImmutable $reported_at
 * @property Dimension $dimension
 * @property string $cumulative_base
 * @property string $original_value
 * @property string $original_unit
 * @property DischargeReportSource $source
 * @property DataConfidence $confidence
 * @property int|null $source_document_id
 * @property string|null $remarks
 * @property int|null $recorded_by_user_id
 * @property CarbonImmutable|null $voided_at
 * @property string|null $void_reason
 * @property CarbonImmutable|null $created_at
 * @property-read Operation $operation
 * @property-read OperationVessel|null $operationVessel
 * @property-read Document|null $sourceDocument
 * @property-read User|null $recordedBy
 */
class DischargeReport extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reported_at' => 'immutable_datetime',
            'dimension' => Dimension::class,
            'cumulative_base' => 'decimal:3',
            'source' => DischargeReportSource::class,
            'confidence' => DataConfidence::class,
            'voided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function cumulative(): Quantity
    {
        return Quantity::fromStorage($this->cumulative_base, $this->dimension);
    }

    /**
     * @param  Builder<DischargeReport>  $query
     * @return Builder<DischargeReport>
     */
    public function scopeStanding(Builder $query): Builder
    {
        return $query->whereNull('voided_at');
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /**
     * @return BelongsTo<OperationVessel, $this>
     */
    public function operationVessel(): BelongsTo
    {
        return $this->belongsTo(OperationVessel::class);
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'source_document_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }
}
