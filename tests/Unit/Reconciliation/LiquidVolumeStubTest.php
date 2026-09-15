<?php

declare(strict_types=1);

namespace Tests\Unit\Reconciliation;

use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Contracts\ReconciliationSubject;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotAvailable;
use App\Domain\Reconciliation\Services\ReconciliationEngine;
use App\Domain\Reconciliation\Strategies\LiquidVolume\LiquidVolumeFigures;
use App\Domain\Reconciliation\Strategies\LiquidVolume\LiquidVolumeReconciliation;
use App\Domain\Reconciliation\Strategies\LiquidVolume\VolumeCorrectionFactor;
use Brick\Math\Exception\RoundingNecessaryException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class LiquidVolumeStubTest extends TestCase
{
    #[Test]
    public function gross_standard_volume_is_observed_volume_times_vcf(): void
    {
        // 25,000.000 m³ × 0.98765 = 24,691.250 m³ (bc)
        $figures = new LiquidVolumeFigures(Quantity::of('25000', UnitOfMeasure::CubicMetre), new VolumeCorrectionFactor('0.98765'));

        $this->assertSame('24691250.000', $figures->grossStandardVolume()->toStorage());
        $this->assertSame('24691.250', $figures->grossStandardVolume()->in(UnitOfMeasure::CubicMetre, 3)->toString());
    }

    #[Test]
    public function implausible_or_imprecise_factors_and_non_volumes_are_rejected(): void
    {
        foreach (['0.5', '1.2', '0.987654'] as $bad) {
            try {
                new VolumeCorrectionFactor($bad);
                $this->fail("VCF {$bad} should be rejected.");
            } catch (InvalidArgumentException|RoundingNecessaryException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        (new VolumeCorrectionFactor('0.99'))->standardize(Quantity::of('100', UnitOfMeasure::MetricTonne));
    }

    #[Test]
    public function the_stub_honours_the_interface_but_never_produces_figures(): void
    {
        $subject = new class implements ReconciliationSubject
        {
            public function reconciliationCargoType(): CargoType
            {
                return CargoType::BulkLiquid;
            }

            public function reconciliationPrimaryMeasure(): PrimaryMeasure
            {
                return PrimaryMeasure::Volume;
            }
        };

        $stub = new LiquidVolumeReconciliation;
        $this->assertSame(ReconciliationStrategyKey::LiquidVolume, $stub->key());
        $this->assertSame(ReconciliationStrategyKey::LiquidVolume, ReconciliationStrategyKey::for(CargoType::BulkLiquid, PrimaryMeasure::Volume));

        // Not registered: the engine refuses liquid cargo rather than guessing.
        $this->assertFalse((new ReconciliationEngine([]))->supports($subject));

        $this->expectException(ReconciliationNotAvailable::class);
        $stub->reconcile($subject);
    }
}
