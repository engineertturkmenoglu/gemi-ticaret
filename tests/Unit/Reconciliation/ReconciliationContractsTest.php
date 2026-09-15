<?php

declare(strict_types=1);

namespace Tests\Unit\Reconciliation;

use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey as Key;
use App\Domain\Reconciliation\ValueObjects\EvidenceReference;
use App\Domain\Reconciliation\ValueObjects\ReconciliationLine;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReconciliationContractsTest extends TestCase
{
    /**
     * @return iterable<string, array{CargoType, PrimaryMeasure, Key}>
     */
    public static function strategyTable(): iterable
    {
        yield 'coal by weight' => [CargoType::BulkDry, PrimaryMeasure::Weight, Key::BulkWeight];
        yield 'gasoil by volume' => [CargoType::BulkLiquid, PrimaryMeasure::Volume, Key::LiquidVolume];
        yield 'vegetable oil by mass' => [CargoType::BulkLiquid, PrimaryMeasure::Weight, Key::BulkWeight];
        yield 'bagged urea by count' => [CargoType::Bagged, PrimaryMeasure::Piece, Key::UnitCount];
        yield 'bagged sugar by weight' => [CargoType::Bagged, PrimaryMeasure::Weight, Key::BulkWeight];
        yield 'steel coils by piece' => [CargoType::Breakbulk, PrimaryMeasure::Piece, Key::UnitCount];
        yield 'containers' => [CargoType::Containerized, PrimaryMeasure::Container, Key::Container];
        yield 'project cargo' => [CargoType::Project, PrimaryMeasure::Piece, Key::Piece];
        yield 'roro units' => [CargoType::RoRo, PrimaryMeasure::Piece, Key::Piece];
    }

    #[Test]
    #[DataProvider('strategyTable')]
    public function the_strategy_follows_cargo_type_and_primary_measure(CargoType $type, PrimaryMeasure $measure, Key $expected): void
    {
        $this->assertSame($expected, Key::for($type, $measure));
        $this->assertContains($measure, $type->allowedPrimaryMeasures());
    }

    #[Test]
    public function moisture_only_governs_solid_cargo_by_weight(): void
    {
        $this->assertTrue(CargoType::BulkDry->canBeMoistureGoverned(PrimaryMeasure::Weight));
        $this->assertTrue(CargoType::Bagged->canBeMoistureGoverned(PrimaryMeasure::Weight));
        $this->assertFalse(CargoType::Bagged->canBeMoistureGoverned(PrimaryMeasure::Piece));
        $this->assertFalse(CargoType::BulkLiquid->canBeMoistureGoverned(PrimaryMeasure::Weight));
    }

    #[Test]
    public function a_figure_is_only_as_trustworthy_as_its_weakest_input(): void
    {
        $this->assertSame(DataConfidence::Estimated, DataConfidence::weakest([DataConfidence::Confirmed, DataConfidence::Estimated, DataConfidence::Surveyor]));
        $this->assertSame(DataConfidence::Missing, DataConfidence::weakest([DataConfidence::Confirmed, DataConfidence::Missing]));
        $this->assertSame(DataConfidence::Missing, DataConfidence::weakest([]));
        $this->assertSame(DataConfidence::Confirmed, DataConfidence::weakest([DataConfidence::Confirmed]));
    }

    private function t(string $tonnes): Quantity
    {
        return Quantity::of($tonnes, UnitOfMeasure::MetricTonne);
    }

    #[Test]
    public function a_result_derives_variance_percent_and_confidence(): void
    {
        $bl = new EvidenceReference('document', '01J0000000000000000000BL01');
        $survey = new EvidenceReference('measurement_event', '01J0000000000000000000DS01');

        $result = new ReconciliationResult(
            strategy: Key::BulkWeight,
            engineVersion: 'bulk-weight@1',
            reference: $this->t('18500'),
            varianceAbs: $this->t('-92.5'),
            withinTolerance: true,
            financialExposure: Money::of('0', 'USD'),
            breakdown: [
                new ReconciliationLine('bl_quantity', $this->t('18500'), DataConfidence::Confirmed, [$bl]),
                new ReconciliationLine('draft_survey', $this->t('18460'), DataConfidence::Surveyor, [$survey, $bl]),
                new ReconciliationLine('destination_total', $this->t('18407.5'), DataConfidence::Imported),
            ],
        );

        $this->assertSame('-0.5000', $result->variancePct->toString());
        $this->assertTrue($result->isShortage());
        $this->assertSame(DataConfidence::Imported, $result->confidence);
        $this->assertCount(2, $result->evidence());
        $this->assertSame($result->fingerprint(), (clone $result)->fingerprint());
        $this->assertSame('-92500.000', $result->jsonSerialize()['variance_abs']['base']);
    }

    #[Test]
    public function a_zero_reference_yields_zero_percent_instead_of_dividing_by_zero(): void
    {
        $result = new ReconciliationResult(Key::UnitCount, 'unit-count@1', Quantity::of('0', UnitOfMeasure::Piece), Quantity::of('0', UnitOfMeasure::Piece), true, null, [
            new ReconciliationLine('tally', Quantity::of('0', UnitOfMeasure::Piece), DataConfidence::Missing),
        ]);

        $this->assertSame('0.0000', $result->variancePct->toString());
        $this->assertSame(DataConfidence::Missing, $result->confidence);
    }

    #[Test]
    public function results_must_explain_themselves_in_one_dimension(): void
    {
        try {
            new ReconciliationResult(Key::BulkWeight, 'v1', $this->t('1'), $this->t('0'), true, null, []);
            $this->fail('An empty breakdown must be rejected.');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }

        $this->expectException(InvalidArgumentException::class);
        new ReconciliationResult(Key::BulkWeight, 'v1', $this->t('1'), $this->t('0'), true, null, [
            new ReconciliationLine('bags', Quantity::of('20', UnitOfMeasure::Piece), DataConfidence::Confirmed),
        ]);
    }
}
