<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Cargo\Enums\ToleranceScope;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Expected-loss and tolerance band per commodity and route (SPEC §4, Phase 4), not one global number.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int|null $commodity_id
 * @property int|null $load_port_id
 * @property int|null $discharge_port_id
 * @property ToleranceScope $scope
 * @property string $expected_loss_pct
 * @property string $tolerance_pct
 * @property string|null $minimum_tolerance_base
 * @property string|null $notes
 * @property-read Commodity|null $commodity
 * @property-read Port|null $loadPort
 * @property-read Port|null $dischargePort
 */
class ToleranceProfile extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['id', 'ulid', 'company_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'scope' => ToleranceScope::class,
            'expected_loss_pct' => 'decimal:4',
            'tolerance_pct' => 'decimal:4',
            'minimum_tolerance_base' => 'decimal:3',
        ];
    }

    /**
     * @return BelongsTo<Commodity, $this>
     */
    public function commodity(): BelongsTo
    {
        return $this->belongsTo(Commodity::class);
    }

    /**
     * @return BelongsTo<Port, $this>
     */
    public function loadPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'load_port_id');
    }

    /**
     * @return BelongsTo<Port, $this>
     */
    public function dischargePort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'discharge_port_id');
    }
}
