<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\SharedOrTenantOwned;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stored exchange rate with its source and date (ADR-012: money is never converted without one). Platform rates
 * (company_id NULL) are visible to every company; a company's own rate of the same day and source wins.
 *
 * @property int $id
 * @property string $ulid
 * @property int|null $company_id
 * @property string $base_currency
 * @property string $quote_currency
 * @property string $rate
 * @property CarbonImmutable $rate_date
 * @property string $source
 * @property string|null $notes
 * @property int|null $created_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $createdBy
 */
class CurrencyRate extends Model
{
    use Auditable, HasPublicUlid, SharedOrTenantOwned;

    protected $table = 'exchange_rates';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:10',
            'rate_date' => 'immutable_date',
        ];
    }

    public function toValueObject(): ExchangeRate
    {
        return new ExchangeRate($this->base_currency, $this->quote_currency, $this->rate, $this->source, $this->rate_date);
    }

    public function pair(): string
    {
        return $this->base_currency.'/'.$this->quote_currency;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
