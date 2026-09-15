<?php

declare(strict_types=1);

namespace Tests\Unit\Money;

use App\Domain\Money\Exceptions\CurrencyMismatch;
use App\Domain\Money\ValueObjects\Money;
use Brick\Math\Exception\RoundingNecessaryException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TypeError;

final class MoneyTest extends TestCase
{
    #[Test]
    public function amounts_are_held_at_storage_scale_without_floating_point_error(): void
    {
        $sum = Money::of('0.1', 'USD')->plus(Money::of('0.2', 'USD'));

        $this->assertSame('0.3000', $sum->toStorage());
        $this->assertTrue($sum->equals(Money::of('0.3', 'USD')));
    }

    #[Test]
    public function floats_are_rejected_by_type(): void
    {
        $this->expectException(TypeError::class);

        /** @phpstan-ignore argument.type */
        Money::of(0.1, 'USD');
    }

    #[Test]
    public function precision_beyond_storage_scale_is_never_silently_dropped(): void
    {
        $this->expectException(RoundingNecessaryException::class);

        Money::of('10.00005', 'USD');
    }

    #[Test]
    public function different_currencies_cannot_be_combined(): void
    {
        $this->expectException(CurrencyMismatch::class);

        Money::of('100', 'USD')->plus(Money::of('100', 'EUR'));
    }

    #[Test]
    public function unknown_currencies_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::of('1', 'ABC');
    }

    #[Test]
    public function multiplication_rounds_half_up_to_storage_scale(): void
    {
        // 18,500.125 t × 87.3333 USD/t = 1,615,676.9666625 (bc) → HALF_UP at 4 places
        $this->assertSame('1615676.9667', Money::of('87.3333', 'USD')->multipliedBy('18500.125')->toStorage());
        $this->assertSame('0.0001', Money::of('0.0001', 'USD')->multipliedBy('0.5')->toStorage());
        $this->assertSame('-12.3457', Money::of('-12.3456', 'EUR')->multipliedBy('1.000005')->toStorage());
    }

    #[Test]
    public function comparisons_and_signs(): void
    {
        $a = Money::of('100.5', 'TRY');

        $this->assertSame(1, $a->compareTo(Money::of('100.4999', 'TRY')));
        $this->assertTrue($a->minus($a)->isZero());
        $this->assertTrue($a->negated()->isNegative());
        $this->assertSame(['amount' => '100.5000', 'currency' => 'TRY'], $a->jsonSerialize());
    }

    #[Test]
    public function display_rounds_to_the_currencys_minor_units(): void
    {
        $this->assertSame('1235', Money::of('1234.5', 'JPY')->toMinorUnitsScale()->toString());
        $this->assertSame('10.013', Money::of('10.0125', 'KWD')->toMinorUnitsScale()->toString());
        $this->assertSame('$1,234.57', Money::of('1234.5650', 'USD')->format('en'));
        $this->assertSame('₺1.234,57', Money::of('1234.5650', 'TRY')->format('tr'));
        $this->assertSame('-$1,234.57', Money::of('-1234.565', 'USD')->format('en'));
        // Beyond float precision (2^53 ≈ 9.0e15) every digit survives.
        $this->assertSame('$9,999,999,999,999,999.99', Money::of('9999999999999999.9900', 'USD')->format('en'));
    }
}
