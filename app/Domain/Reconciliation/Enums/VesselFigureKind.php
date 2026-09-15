<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Enums;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Sof\Enums\PortSide;
use App\Models\Commodity;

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
    case LoadTally = 'load_tally';
    case DischargeTally = 'discharge_tally';

    public function point(): MeasurementPoint
    {
        return match ($this) {
            self::BillOfLading => MeasurementPoint::Origin,
            self::LoadDraftSurvey, self::DischargeDraftSurvey => MeasurementPoint::DraftSurvey,
            self::ShipFigureLoad, self::ShipFigureDischarge => MeasurementPoint::ShipFigure,
            self::LoadTally, self::DischargeTally => MeasurementPoint::PieceCount,
        };
    }

    public function method(): MeasurementMethod
    {
        return match ($this) {
            self::LoadDraftSurvey, self::DischargeDraftSurvey => MeasurementMethod::DraftSurvey,
            self::LoadTally, self::DischargeTally => MeasurementMethod::Tally,
            default => MeasurementMethod::Declared,
        };
    }

    public function side(): PortSide
    {
        return match ($this) {
            self::BillOfLading, self::LoadDraftSurvey, self::ShipFigureLoad, self::LoadTally => PortSide::Load,
            self::DischargeDraftSurvey, self::ShipFigureDischarge, self::DischargeTally => PortSide::Discharge,
        };
    }

    public function defaultConfidence(): DataConfidence
    {
        return match ($this) {
            self::LoadDraftSurvey, self::DischargeDraftSurvey, self::LoadTally, self::DischargeTally => DataConfidence::Surveyor,
            default => DataConfidence::Confirmed,
        };
    }

    public function isSurvey(): bool
    {
        return $this->method() === MeasurementMethod::DraftSurvey;
    }

    public function isTally(): bool
    {
        return $this->method() === MeasurementMethod::Tally;
    }

    /**
     * The dimension a figure of this kind must be in, when fixed (a draft survey is a weight, a tally a count).
     */
    public function requiredDimension(): ?Dimension
    {
        return match (true) {
            $this->isSurvey() => Dimension::Mass,
            $this->isTally() => Dimension::Count,
            default => null,
        };
    }

    /**
     * Kinds that make sense for a commodity: tallies for counted cargo, surveys for weighed cargo.
     *
     * @return list<self>
     */
    public static function relevantFor(Commodity $commodity): array
    {
        $dimensions = $commodity->measuredDimensions();

        return array_values(array_filter(self::cases(), fn (self $kind) => $kind->requiredDimension() === null || in_array($kind->requiredDimension(), $dimensions, true)));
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
