<?php

declare(strict_types=1);

namespace Tests\Unit\Logistics;

use App\Domain\Logistics\Services\IdentifierNormalizer;
use App\Domain\Logistics\ValueObjects\ContainerNumber;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class IdentifiersTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function containers(): iterable
    {
        // Reference examples with published check digits.
        yield 'CSQU 305438 3' => ['CSQU3054383', true];
        yield 'with spaces and dash' => ['csqu 305438-3', true];
        yield 'wrong check digit' => ['CSQU3054384', false];
        yield 'invalid category letter' => ['CSQX3054383', false];
        yield 'too short' => ['CSQU305438', false];
    }

    #[Test]
    #[DataProvider('containers')]
    public function container_numbers_follow_iso_6346(string $number, bool $valid): void
    {
        $this->assertSame($valid, ContainerNumber::isValid($number));
    }

    #[Test]
    public function identifiers_normalize_to_one_matching_key(): void
    {
        $normalizer = new IdentifierNormalizer;

        foreach (['31 abc 123', '31-ABC-123', '31ABC123', ' 31 abç 123 '] as $written) {
            $this->assertSame('31ABC123', $normalizer->normalize($written), $written);
        }
    }
}
