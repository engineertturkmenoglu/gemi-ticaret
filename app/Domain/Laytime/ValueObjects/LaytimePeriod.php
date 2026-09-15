<?php

declare(strict_types=1);

namespace App\Domain\Laytime\ValueObjects;

use App\Domain\Laytime\Enums\LaytimeEffect;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * An interruption or event period from the statement of facts (or entered manually) with its laytime effect.
 */
final readonly class LaytimePeriod
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public string $code,
        public LaytimeEffect $effect,
        public ?string $reference = null,
        public bool $manual = false,
    ) {
        if ($to->lessThanOrEqualTo($from)) {
            throw new InvalidArgumentException("Period [{$code}] must end after it starts.");
        }
    }

    public function covers(CarbonImmutable $from, CarbonImmutable $to): bool
    {
        return $this->from->lessThanOrEqualTo($from) && $this->to->greaterThanOrEqualTo($to);
    }

    /**
     * @return array<string, string|bool|null>
     */
    public function canonical(): array
    {
        return ['f' => $this->from->toIso8601ZuluString(), 't' => $this->to->toIso8601ZuluString(), 'c' => $this->code, 'e' => $this->effect->value, 'r' => $this->reference, 'm' => $this->manual];
    }
}
