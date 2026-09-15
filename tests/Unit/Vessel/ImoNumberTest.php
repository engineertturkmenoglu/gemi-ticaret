<?php

declare(strict_types=1);

namespace Tests\Unit\Vessel;

use App\Domain\Vessel\ValueObjects\ImoNumber;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ImoNumberTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function numbers(): iterable
    {
        // 9*7 + 0*6 + 7*5 + 4*4 + 7*3 + 2*2 = 139 → check digit 9
        yield 'valid' => ['9074729', true];
        yield 'valid with prefix' => ['IMO 9074729', true];
        yield 'wrong check digit' => ['9074728', false];
        yield 'too short' => ['907472', false];
        yield 'letters' => ['90747A9', false];
        yield 'empty' => ['', false];
    }

    #[Test]
    #[DataProvider('numbers')]
    public function the_check_digit_is_validated(string $input, bool $valid): void
    {
        $this->assertSame($valid, ImoNumber::isValid($input));
    }

    #[Test]
    public function the_prefix_is_normalized_away_and_invalid_numbers_throw(): void
    {
        $this->assertSame('9074729', (string) ImoNumber::fromString(' imo9074729 '));

        $this->expectException(InvalidArgumentException::class);
        // 1234567 happens to be valid (check digit 7); 1234568 is not.
        ImoNumber::fromString('1234568');
    }
}
