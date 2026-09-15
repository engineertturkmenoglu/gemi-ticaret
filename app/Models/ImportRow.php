<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Import\Enums\ImportRowStatus;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A spreadsheet row after validation: its normalized values, problems and outcome. Not audited
 * row by row; the batch and the trips it creates are.
 *
 * @property int $id
 * @property int $company_id
 * @property int $import_batch_id
 * @property int $row_number
 * @property string $fingerprint
 * @property ImportRowStatus $status
 * @property array<string, string|null> $data
 * @property list<string>|null $errors
 * @property list<string>|null $warnings
 * @property int|null $transport_leg_id
 * @property CarbonImmutable|null $created_at
 * @property-read ImportBatch $batch
 * @property-read TransportLeg|null $leg
 */
class ImportRow extends Model
{
    use BelongsToCompany;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ImportRowStatus::class,
            'data' => 'array',
            'errors' => 'array',
            'warnings' => 'array',
            'row_number' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<ImportBatch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    /**
     * @return BelongsTo<TransportLeg, $this>
     */
    public function leg(): BelongsTo
    {
        return $this->belongsTo(TransportLeg::class, 'transport_leg_id');
    }
}
