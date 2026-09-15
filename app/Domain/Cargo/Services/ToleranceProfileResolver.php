<?php

declare(strict_types=1);

namespace App\Domain\Cargo\Services;

use App\Domain\Cargo\Enums\ToleranceScope;
use App\Models\Commodity;
use App\Models\Port;
use App\Models\ToleranceProfile;

/**
 * Picks the most specific tolerance profile of the current company. Specificity weights:
 * commodity 4, discharge port 2, load port 1 (a commodity-wide rule beats a route-only rule).
 */
final class ToleranceProfileResolver
{
    public function resolve(ToleranceScope $scope, ?Commodity $commodity, ?Port $loadPort = null, ?Port $dischargePort = null): ?ToleranceProfile
    {
        $candidates = ToleranceProfile::query()
            ->where('scope', $scope)
            ->where(fn ($q) => $q->whereNull('commodity_id')->when($commodity, fn ($q2) => $q2->orWhere('commodity_id', $commodity?->id)))
            ->where(fn ($q) => $q->whereNull('load_port_id')->when($loadPort, fn ($q2) => $q2->orWhere('load_port_id', $loadPort?->id)))
            ->where(fn ($q) => $q->whereNull('discharge_port_id')->when($dischargePort, fn ($q2) => $q2->orWhere('discharge_port_id', $dischargePort?->id)))
            ->limit(8)
            ->get();

        return $candidates
            ->sortByDesc(fn (ToleranceProfile $p): int => ($p->commodity_id !== null ? 4 : 0) + ($p->discharge_port_id !== null ? 2 : 0) + ($p->load_port_id !== null ? 1 : 0))
            ->first();
    }
}
