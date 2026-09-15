<?php

declare(strict_types=1);

namespace App\Domain\Logistics\ValueObjects;

use App\Domain\Logistics\Exceptions\InvalidTrip;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use Brick\Math\BigDecimal;

/**
 * A weighbridge ticket: gross and tare (net = gross − tare), or a stated net only. Values keep the
 * unit written on the ticket as evidence; calculations use base-unit quantities.
 */
final readonly class WeighbridgeReading
{
    private function __construct(
        public Quantity $net,
        public ?Quantity $gross,
        public ?Quantity $tare,
        public string $originalValue,
        public UnitOfMeasure $unit,
    ) {}

    public static function from(?string $gross, ?string $tare, ?string $net, UnitOfMeasure $unit): self
    {
        if ($unit->dimension() !== Dimension::Mass) {
            throw new InvalidTrip('unit', 'trips.errors.mass_unit');
        }

        if ($gross !== null && $tare !== null) {
            $grossQ = Quantity::of($gross, $unit);
            $tareQ = Quantity::of($tare, $unit);

            if (! $tareQ->base->isPositive() || $grossQ->compareTo($tareQ) <= 0) {
                throw new InvalidTrip('gross', 'trips.errors.gross_tare');
            }

            $computedNet = BigDecimal::of($gross)->minus($tare);
            if ($net !== null && ! BigDecimal::of($net)->isEqualTo($computedNet)) {
                throw new InvalidTrip('net', 'trips.errors.net_mismatch');
            }

            return new self($grossQ->minus($tareQ), $grossQ, $tareQ, $computedNet->toString(), $unit);
        }

        if ($net === null || ($gross !== null xor $tare !== null)) {
            throw new InvalidTrip('net', 'trips.errors.reading_incomplete');
        }

        $netQ = Quantity::of($net, $unit);
        if (! $netQ->base->isPositive()) {
            throw new InvalidTrip('net', 'trips.errors.gross_tare');
        }

        return new self($netQ, null, null, $net, $unit);
    }
}
