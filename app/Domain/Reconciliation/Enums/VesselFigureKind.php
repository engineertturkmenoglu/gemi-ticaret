<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Enums;

use App\Domain\Sof\Enums\PortSide;

/**
 * The vessel-level quantity figures a bulk reconciliation is built from. Each kind is a fixed
 * combination of measurement point, method and port side, so figures stay comparable.
 */
enum VesselFigureKind: string
{
    case BillOfLading = 'bill_of_lading';
    case LoadDraftSurvey = 'load_draft_survey';
    case DischargeDraftSurvey = 'discharge_draft_survey';
    case ShipFigureLoad = 'ship_figure_load';
    case ShipFigureDischarge = 'ship_figure_discharge';

    public function point(): MeasurementPoint
    {
        return match ($this) {
            self::BillOfLading => MeasurementPoint::Origin,
            self::LoadDraftSurvey, self::DischargeDraftSurvey => MeasurementPoint::DraftSurvey,
            self::ShipFigureLoad, self::ShipFigureDischarge => MeasurementPoint::ShipFigure,
        };
    }

    public function method(): MeasurementMethod
    {
        return match ($this) {
            self::LoadDraftSurvey, self::DischargeDraftSurvey => MeasurementMethod::DraftSurvey,
            default => MeasurementMethod::Declared,
        };
    }

    public function side(): PortSide
    {
        return match ($this) {
            self::BillOfLading, self::LoadDraftSurvey, self::ShipFigureLoad => PortSide::Load,
            self::DischargeDraftSurvey, self::ShipFigureDischarge => PortSide::Discharge,
        };
    }

    public function defaultConfidence(): DataConfidence
    {
        return match ($this) {
            self::LoadDraftSurvey, self::DischargeDraftSurvey => DataConfidence::Surveyor,
            default => DataConfidence::Confirmed,
        };
    }

    public function isSurvey(): bool
    {
        return $this->method() === MeasurementMethod::DraftSurvey;
    }

    public static function fromMeasurement(MeasurementPoint $point, MeasurementMethod $method, ?PortSide $side): ?self
    {
        foreach (self::cases() as $kind) {
            if ($kind->point() === $point && $kind->method() === $method && $kind->side() === $side) {
                return $kind;
            }
        }

        return null;
    }

    public function label(): string
    {
        return __('quantities.kinds.'.$this->value);
    }

    /**
     * @return list<DataConfidence>
     */
    public static function allowedConfidence(): array
    {
        return [DataConfidence::Confirmed, DataConfidence::Surveyor, DataConfidence::Estimated, DataConfidence::Disputed];
    }
}
