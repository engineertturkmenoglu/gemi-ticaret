<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Enums;

enum MeasurementMethod: string
{
    case DraftSurvey = 'draft_survey';
    case Weighbridge = 'weighbridge';
    case FlowMeter = 'flow_meter';
    case TankGauge = 'tank_gauge';
    case Ullage = 'ullage';
    case Tally = 'tally';
    case Assay = 'assay';
    /** A figure stated on a document (bill of lading, ship's figure) rather than measured by us. */
    case Declared = 'declared';
}
