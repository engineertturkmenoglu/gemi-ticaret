<?php

declare(strict_types=1);

namespace App\Domain\Reporting\ValueObjects;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What working with one vessel has actually been like: her voyages, how fast she discharged, what her laytime
 * cost us, and what we made. Every figure is read through the service that owns it, so the record cannot
 * disagree with the operation it came from.
 */
final readonly class VesselRecord
{
    /**
     * @param  list<array{
     *     reference: string, ulid: string, title: string|null, route: string, cargo: string,
     *     status: string, statusLabel: string, quantity: Quantity|null, discharged: Quantity|null,
     *     perDay: Quantity|null, shared: bool, demurrage: Money|null, despatch: Money|null, result: Money|null,
     *     exceptions: int, startedOn: CarbonImmutable|null
     * }>  $voyages
     * @param  list<string>  $gaps
     */
    public function __construct(
        public string $currency,
        public array $voyages,
        public int $voyageCount,
        public int $activeCount,
        public ?Quantity $cargoCarried,
        public ?Quantity $averagePerDay,
        public Money $demurrage,
        public Money $despatch,
        public int $openClaims,
        public Money $claimed,
        public int $openExceptions,
        public Money $result,
        public bool $showsMoney,
        public array $gaps,
    ) {}

    /**
     * Demurrage minus despatch: what her laytime has cost, net.
     */
    public function laytimeNet(): Money
    {
        return $this->demurrage->minus($this->despatch);
    }

    public function hasVoyages(): bool
    {
        return $this->voyages !== [];
    }

    /**
     * Share of voyages that finished without an open exception — a blunt but honest reliability figure.
     */
    public function cleanShare(): ?BigDecimal
    {
        if ($this->voyages === []) {
            return null;
        }
        $clean = count(array_filter($this->voyages, fn (array $voyage) => $voyage['exceptions'] === 0));

        return BigDecimal::of($clean)->multipliedBy(100)->dividedBy(count($this->voyages), 0, RoundingMode::HalfUp);
    }
}
