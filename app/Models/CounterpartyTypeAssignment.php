<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property int $company_id
 * @property int $counterparty_id
 * @property CounterpartyType $type
 */
class CounterpartyTypeAssignment extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'counterparty_types';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['type' => CounterpartyType::class];
    }
}
