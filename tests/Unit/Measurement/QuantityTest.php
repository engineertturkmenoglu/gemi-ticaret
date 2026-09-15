<?php

declare(strict_types=1);

namespace Tests\Unit\Measurement;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\Exceptions\DimensionMismatch;
use App\Domain\Measurement\ValueObjects\Quantity;
use Brick\Math\BigDecimal;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class QuantityTest extends TestCase
{
    /**
     * @return iterable<string, array{string, UnitOfMeasure, string}>
     */
    public static function exactConversions(): iterable
    {
        yield 'MV Aurora BL 18,500 t' => ['18500', UnitOfMeasure::MetricTonne, '18500000.000'];
        yield 'long ton' => ['1', UnitOfMeasure::LongTon, '1016.047'];
        yield 'short ton' => ['1', UnitOfMeasure::ShortTon, '907.185'];
        yield 'pound' => ['2240', UnitOfMeasure::Pound, '1016.047'];
        yield 'cubic metre' => ['12.5', UnitOfMeasure::CubicMetre, '12500.000'];
        yield 'US barrel' => ['1000', UnitOfMeasure::UsBarrel, '158987.295'];
        yield 'US gallon' => ['42', UnitOfMeasure::UsGallon, '158.987'];
        yield 'bags' => ['1200', UnitOfMeasure::Piece, '1200'];
    }

    #[Test]
    #[DataProvider('exactConversions')]
    public function values_are_normalized_to_base_units(string $value, UnitOfMeasure $unit, string $storage): void
    {
        $this->assertSame($storage, Quantity::of($value, $unit)->toStorage());
    }

    #[Test]
    public function every_unit_has_a_consistent_dimension_and_positive_factor(): void
    {
        foreach (UnitOfMeasure::cases() as $unit) {
            $this->assertTrue(BigDecimal::of($unit->factorToBase())->isPositive(), $unit->value);
            $this->assertContains($unit, UnitOfMeasure::forDimension($unit->dimension()));
        }

        foreach (Dimension::cases() as $dimension) {
            $this->assertSame('1', $dimension->baseUnit()->factorToBase());
        }
    }

    #[Test]
    public function full_precision_is_kept_internally_until_storage(): void
    {
        // 2240 lb is exactly one long ton; rounding only happens at the storage/display edge.
        $pounds = Quantity::of('2240', UnitOfMeasure::Pound);

        $this->assertSame('1.000000', $pounds->in(UnitOfMeasure::LongTon, 6)->toString());
        $this->assertSame('1016.0469088', $pounds->base->strippedOfTrailingZeros()->toString());
    }

    #[Test]
    public function round_trips_are_exact_at_the_requested_scale(): void
    {
        // 18,523,417 kg ÷ 0.45359237 kg/lb = 40,837,144.147… lb
        $quantity = Quantity::of('18523.417', UnitOfMeasure::MetricTonne);

        $this->assertSame('18523.417', $quantity->in(UnitOfMeasure::MetricTonne, 3)->toString());
        $this->assertSame('40837144.15', $quantity->in(UnitOfMeasure::Pound, 2)->toString());
    }

    #[Test]
    public function arithmetic_stays_within_a_dimension(): void
    {
        $port = Quantity::of('32.140', UnitOfMeasure::MetricTonne);
        $destination = Quantity::of('31960', UnitOfMeasure::Kilogram);

        $this->assertSame('180.000', $port->minus($destination)->toStorage());
        $this->assertSame(1, $port->compareTo($destination));
        $this->assertSame('64100.000', $port->plus($destination)->toStorage());

        $this->expectException(DimensionMismatch::class);
        $port->plus(Quantity::of('40', UnitOfMeasure::CubicMetre));
    }

    #[Test]
    public function converting_into_a_unit_of_another_dimension_is_refused(): void
    {
        $this->expectException(DimensionMismatch::class);

        Quantity::of('1', UnitOfMeasure::MetricTonne)->in(UnitOfMeasure::Litre, 3);
    }

    #[Test]
    public function stored_values_rehydrate_unchanged(): void
    {
        $stored = Quantity::of('18500.25', UnitOfMeasure::MetricTonne)->toStorage();

        $this->assertSame($stored, Quantity::fromStorage($stored, Dimension::Mass)->toStorage());
        $this->assertTrue(Quantity::zero(Dimension::Count)->isZero());
    }
}
