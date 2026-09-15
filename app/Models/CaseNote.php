<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Cases\Enums\CaseNoteKind;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Money\ValueObjects\Money;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The case timeline: notes, correspondence (in/out), status changes and recoveries. Append-only.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $case_file_id
 * @property CaseNoteKind $kind
 * @property string|null $body
 * @property string|null $direction
 * @property string|null $amount
 * @property string|null $currency
 * @property string|null $external_reference
 * @property CaseStatus|null $from_status
 * @property CaseStatus|null $to_status
 * @property CarbonImmutable $occurred_on
 * @property int|null $user_id
 * @property CarbonImmutable|null $created_at
 * @property-read CaseFile $caseFile
 * @property-read User|null $user
 */
class CaseNote extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => CaseNoteKind::class,
            'from_status' => CaseStatus::class,
            'to_status' => CaseStatus::class,
            'amount' => 'decimal:4',
            'occurred_on' => 'immutable_date',
        ];
    }

    public function money(): ?Money
    {
        return $this->amount !== null && $this->currency !== null ? Money::of($this->amount, $this->currency) : null;
    }

    /**
     * @return BelongsTo<CaseFile, $this>
     */
    public function caseFile(): BelongsTo
    {
        return $this->belongsTo(CaseFile::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
