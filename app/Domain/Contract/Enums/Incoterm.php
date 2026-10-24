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

    /**
     * C- and D-terms: the seller contracts and pays for the main carriage — for a ship, the freight.
     */
    public function sellerPaysMainCarriage(): bool
    {
        return in_array($this, [self::CFR, self::CIF, self::CPT, self::CIP, self::DAP, self::DPU, self::DDP], true);
    }

    /**
     * CIF and CIP oblige the seller to insure the cargo for the buyer.
     */
    public function sellerInsures(): bool
    {
        return in_array($this, [self::CIF, self::CIP], true);
    }

    /**
     * D-terms: the seller carries the risk until the named destination.
     */
    public function sellerBearsRiskToDestination(): bool
    {
        return in_array($this, [self::DAP, self::DPU, self::DDP], true);
    }

    /**
     * EXW, FCA and FAS leave loading onto the ship to the buyer; from FOB on the seller loads.
     */
    public function buyerLoads(): bool
    {
        return in_array($this, [self::EXW, self::FCA, self::FAS], true);
    }

    /**
     * E- and F-terms: the buyer arranges and pays the main carriage, so discharge at destination is the buyer's.
     */
    public function buyerArrangesCarriage(): bool
    {
        return in_array($this, [self::EXW, self::FCA, self::FAS, self::FOB], true);
    }

    /**
     * Only DDP makes the seller clear the goods for import and pay the duties.
     */
    public function sellerClearsImport(): bool
    {
        return $this === self::DDP;
    }
}
