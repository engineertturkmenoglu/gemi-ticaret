<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Operation\Enums\OperationStatus;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $company_id
 * @property int $operation_id
 * @property OperationStatus|null $from_status
 * @property OperationStatus $to_status
 * @property string|null $reason
 * @property int|null $changed_by_user_id
 * @property CarbonImmutable $changed_at
 * @property-read User|null $changedBy
 */
class OperationStatusChange extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $dateFormat = 'Y-m-d H:i:s.u';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_status' => OperationStatus::class,
            'to_status' => OperationStatus::class,
            'changed_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function changedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by_user_id');
    }
}
