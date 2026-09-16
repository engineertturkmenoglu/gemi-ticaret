<?php

declare(strict_types=1);

namespace App\Domain\Finance\Services;

use App\Domain\Reconciliation\Enums\TransportMode;
use App\Models\CarrierRate;
use App\Models\Commodity;
use App\Models\Counterparty;
use App\Models\Port;
use Carbon\CarbonImmutable;

/**
 * The tariff to apply: valid on the date, matching carrier and mode, and as specific as possible
 * (destination > commodity > discharge port > load port); ties go to the newest validity.
 */
final class CarrierRateResolver
{
    public function resolve(
        Counterparty $carrier,
        TransportMode $mode,
        CarbonImmutable $on,
        ?Commodity $commodity = null,
        ?Port $loadPort = null,
        ?Port $dischargePort = null,
        ?string $destination = null,
    ): ?CarrierRate {
        $date = $on->toDateString();

        return CarrierRate::query()
            ->where('carrier_id', $carrier->id)
            ->where('mode', $mode)
            ->where('valid_from', '<=', $date)
            ->where(fn ($q) => $q->whereNull('valid_to')->orWhere('valid_to', '>=', $date))
            ->where(fn ($q) => $q->whereNull('commodity_id')->when($commodity !== null, fn ($w) => $w->orWhere('commodity_id', $commodity?->id)))
            ->where(fn ($q) => $q->whereNull('load_port_id')->when($loadPort !== null, fn ($w) => $w->orWhere('load_port_id', $loadPort?->id)))
            ->where(fn ($q) => $q->whereNull('discharge_port_id')->when($dischargePort !== null, fn ($w) => $w->orWhere('discharge_port_id', $dischargePort?->id)))
            ->where(fn ($q) => $q->whereNull('destination')->when($destination !== null && trim($destination) !== '', fn ($w) => $w->orWhere('destination', trim((string) $destination))))
            ->get()
            ->sortByDesc(fn (CarrierRate $rate) => [$rate->specificity(), $rate->valid_from->getTimestamp(), $rate->id])
            ->first();
    }
}
