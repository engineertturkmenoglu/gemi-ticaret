<?php

declare(strict_types=1);

namespace App\Domain\Contract\Enums;

/**
 * Incoterms® 2020.
 *
 * For a sale, the term also says who carries the cargo inland once it is off the ship: the D-terms (and the
 * C-terms of carriage to a named place, CPT/CIP) deliver at the buyer's place, so the trucking is the seller's;
 * every term that delivers at the ship or the port (EXW, FCA, FAS, FOB, CFR, CIF) leaves it to the buyer.
 */
enum Incoterm: string
{
    case EXW = 'EXW';
    case FCA = 'FCA';
    case FAS = 'FAS';
    case FOB = 'FOB';
    case CFR = 'CFR';
    case CIF = 'CIF';
    case CPT = 'CPT';
    case CIP = 'CIP';
    case DAP = 'DAP';
    case DPU = 'DPU';
    case DDP = 'DDP';

    public function sellerCarriesInland(): bool
    {
        return in_array($this, [self::CPT, self::CIP, self::DAP, self::DPU, self::DDP], true);
    }
}
