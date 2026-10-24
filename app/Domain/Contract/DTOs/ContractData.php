<?php

declare(strict_types=1);

namespace App\Domain\Contract\DTOs;

use App\Domain\Contract\Enums\CargoHandling;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\IncotermVariant;
use App\Domain\Contract\Enums\InlandLogistics;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Models\Commodity;
use App\Models\Counterparty;
use App\Models\Port;
use Carbon\CarbonImmutable;

/**
 * Decimal values are strings exactly as entered (never floats).
 */
final readonly class ContractData
{
    public function __construct(
        public ContractType $type,
        public string $reference,
        public ContractStatus $status,
        public Counterparty $counterparty,
        public ?Commodity $commodity = null,
        public ?CarbonImmutable $contractDate = null,
        public ?Incoterm $incoterm = null,
        public ?Port $loadPort = null,
        public ?Port $dischargePort = null,
        public ?CarbonImmutable $laycanStart = null,
        public ?CarbonImmutable $laycanEnd = null,
        public ?string $quantity = null,
        public ?UnitOfMeasure $quantityUnit = null,
        public ?string $quantityTolerancePct = null,
        public ?PriceBasis $priceBasis = null,
        public ?string $unitPrice = null,
        public ?string $priceCurrency = null,
        public ?UnitOfMeasure $priceUnit = null,
        public ?string $priceFormula = null,
        public ?string $dischargeRate = null,
        public ?UnitOfMeasure $dischargeRateUnit = null,
        public ?LaytimeBasis $laytimeBasis = null,
        public ?int $noticeTimeHours = null,
        public ?string $laytimeAllowedHours = null,
        public ?string $demurrageRatePerDay = null,
        public ?string $despatchRatePerDay = null,
        public ?string $demurrageCurrency = null,
        public ?int $claimTimeBarDays = null,
        public ?string $notes = null,
        // A sale only: who trucks the cargo inland; null follows the Incoterm.
        public ?InlandLogistics $inlandLogistics = null,
        // A sale or purchase: the qualifier on its Incoterm (FOB stowed & trimmed, free out, liner out).
        public ?IncotermVariant $incotermVariant = null,
        // A charter: who loads and discharges the ship (liner, FI, FO, FIO, FIOS, FIOST).
        public ?CargoHandling $cargoHandling = null,
    ) {}
}
