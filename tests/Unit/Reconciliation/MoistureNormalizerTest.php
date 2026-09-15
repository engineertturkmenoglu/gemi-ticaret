<?php

declare(strict_types=1);

namespace Tests\Unit\Reconciliation;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\MeasurementMethod;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Services\MoistureNormalizer;
use App\Domain\Sof\Enums\PortSide;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class MoistureNormalizerTest extends TestCase
{
    #[Test]
    public function wet_tonnes_are_converted_to_dry_tonnes_exactly(): void
    {
        $normalizer = new MoistureNormalizer;

        // 18,500 WMT at 8.5 % → 16,927.5 DMT
        $this->assertSame('16927500.000', $normalizer->dry(Quantity::of('18500', UnitOfMeasure::MetricTonne), '8.5')->toStorage());
        // 32.14 t at 9.3721 % → 32,140 × 0.906279 = 29,127.80706 kg → rounded to grams
        $this->assertSame('29127.807', $normalizer->dry(Quantity::of('32.14', UnitOfMeasure::MetricTonne), '9.3721')->toStorage());
        $this->assertSame('1000.000', $normalizer->dry(Quantity::of('1000', UnitOfMeasure::Kilogram), '0')->toStorage());
    }

    #[Test]
    public function moisture_must_be_a_valid_wet_basis_percentage_of_a_mass(): void
    {
        $normalizer = new MoistureNormalizer;

        foreach (['-0.1', '100', '120'] as $invalid) {
            try {
                $normalizer->dry(Quantity::of('1', UnitOfMeasure::MetricTonne), $invalid);
                $this->fail("Moisture {$invalid} was accepted.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $normalizer->dry(Quantity::of('1', UnitOfMeasure::CubicMetre), '5');
    }

    #[Test]
    public function every_figure_kind_maps_to_a_unique_point_method_and_side(): void
    {
        $signatures = [];
        foreach (VesselFigureKind::cases() as $kind) {
            $signatures[] = $kind->point()->value.'/'.$kind->method()->value.'/'.$kind->side()->value;
            $this->assertSame($kind, VesselFigureKind::fromMeasurement($kind->point(), $kind->method(), $kind->side()));
        }

        $this->assertSame($signatures, array_values(array_unique($signatures)));
        $this->assertNull(VesselFigureKind::fromMeasurement(MeasurementPoint::WeighbridgePort, MeasurementMethod::Weighbridge, null));
        $this->assertNull(VesselFigureKind::fromMeasurement(MeasurementPoint::DraftSurvey, MeasurementMethod::DraftSurvey, null));
        $this->assertSame(PortSide::Discharge, VesselFigureKind::DischargeDraftSurvey->side());
    }
}
