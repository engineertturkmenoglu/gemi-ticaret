<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A record in a case's evidence pack (anomaly, trip, measurement, photo, reconciliation run, document).
 *
 * @property int $id
 * @property int $company_id
 * @property int $case_file_id
 * @property string $evidence_type
 * @property int $evidence_id
 * @property string|null $note
 * @property int|null $added_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property-read CaseFile $caseFile
 * @property-read Model|null $subject
 */
class CaseEvidence extends Model
{
    use BelongsToCompany;

    protected $table = 'case_evidence';

    protected $guarded = ['*'];

    /**
     * @return BelongsTo<CaseFile, $this>
     */
    public function caseFile(): BelongsTo
    {
        return $this->belongsTo(CaseFile::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'evidence_type', 'evidence_id');
    }
}
