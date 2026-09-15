<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Enums;

/**
 * Where along the chain a quantity was observed (SPEC §3.2). New cargo types add points, not columns.
 */
enum MeasurementPoint: string
{
    case Origin = 'origin';
    case DraftSurvey = 'draft_survey';
    case ShoreTank = 'shore_tank';
    case ShipFigure = 'ship_figure';
    case GateIn = 'gate_in';
    case WeighbridgePort = 'weighbridge_port';
    case WeighbridgeDestination = 'weighbridge_dest';
    case TankGaugeDestination = 'tank_gauge_dest';
    case PieceCount = 'piece_count';
    case ContainerTally = 'container_tally';
}
