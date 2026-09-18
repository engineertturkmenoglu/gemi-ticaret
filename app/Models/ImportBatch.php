<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Import\Enums\ImportStatus;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One uploaded spreadsheet moving through mapping → validation → queued commit.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property int $document_id
 * @property int|null $created_by_user_id
 * @property string $kind
 * @property ImportStatus $status
 * @property list<string> $headers
 * @property list<list<string>> $sample
 * @property array<string, int>|null $mapping
 * @property array{unit?: string, date_format?: string, decimal_separator?: string, vessel?: string|null}|null $options
 * @property int $total_rows
 * @property int $valid_rows
 * @property int $invalid_rows
 * @property int $duplicate_rows
 * @property int $warning_rows
 * @property int $imported_rows
 * @property int $failed_rows
 * @property string|null $failure
 * @property CarbonImmutable|null $validated_at
 * @property CarbonImmutable|null $queued_at
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable|null $created_at
 * @property-read Operation $operation
 * @property-read Document $document
 * @property-read User|null $createdBy
 */
class ImportBatch extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    public const string KIND_TRUCK_TRIPS = 'truck_trips';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImportStatus::class,
            'headers' => 'array',
            'sample' => 'array',
            'mapping' => 'array',
            'options' => 'array',
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'invalid_rows' => 'integer',
            'duplicate_rows' => 'integer',
            'warning_rows' => 'integer',
            'imported_rows' => 'integer',
            'failed_rows' => 'integer',
            'validated_at' => 'immutable_datetime',
            'queued_at' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return HasMany<ImportRow, $this>
     */
    public function rows(): HasMany
    {
        return $this->hasMany(ImportRow::class);
    }
}
