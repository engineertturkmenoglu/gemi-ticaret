<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Remembers which time-bar alert was sent for a case, so the daily run never repeats a threshold.
 *
 * @property int $id
 * @property int $company_id
 * @property int $case_file_id
 * @property int $threshold_days
 * @property CarbonImmutable $time_bar_on
 * @property int $recipients
 */
class ClaimTimeBarAlert extends Model
{
    use BelongsToCompany;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['time_bar_on' => 'immutable_date', 'threshold_days' => 'integer', 'recipients' => 'integer'];
    }
}
