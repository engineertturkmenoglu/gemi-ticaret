<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\LiquidVolume;

use App\Domain\Reconciliation\Contracts\ReconciliationSubject;

/**
 * What a liquid-bulk subject must provide once liquid reconciliation is implemented. These map to
 * MeasurementEvent points (ship_figure, shore_tank, tank_gauge_dest) recorded in Phase 3, so adding
 * the strategy body requires no schema change.
 */
interface LiquidVolumeInputs extends ReconciliationSubject
{
    /** Ship's figures after loading / before discharge. */
    public function shipFigures(): ?LiquidVolumeFigures;

    /** Shore tank figures at the terminal (the usual commercial reference). */
    public function shoreTankFigures(): ?LiquidVolumeFigures;

    /** Remaining on board after discharge (ROB), same correction basis. */
    public function remainingOnBoard(): ?LiquidVolumeFigures;

    /** On board quantity before loading (OBQ). */
    public function onBoardQuantity(): ?LiquidVolumeFigures;
}
