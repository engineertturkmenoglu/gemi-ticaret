<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Services;

use App\Domain\Intelligence\Contracts\ProposalSchema;
use App\Domain\Intelligence\Exceptions\InvalidProposal;
use App\Domain\Intelligence\ValueObjects\ProposedSofEvent;
use App\Domain\Sof\Enums\PortSide;
use App\Models\SofEventType;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Validates a proposed statement-of-facts entry: the event type must be one this company actually has, the
 * port side must be real, the times must be times, and a period must end after it starts. Anything else is
 * not a proposal — it is a sentence about a ship.
 */
final class SofEventSchema implements ProposalSchema
{
    /** @var array<string, SofEventType>|null */
    private ?array $types = null;

    public function has(string $path): bool
    {
        return preg_match('/^event\.\d{1,3}$/', $path) === 1;
    }

    /**
     * @return array<string, SofEventType> code => type, the ones this company can record
     */
    public function types(): array
    {
        return $this->types ??= SofEventType::query()->where('is_active', true)->orderBy('id')->get()
            ->mapWithKeys(fn (SofEventType $type) => [$type->code => $type])->all();
    }

    /**
     * @throws InvalidProposal
     */
    public function decode(string $path, string $value): ProposedSofEvent
    {
        $parts = explode('|', trim($value));
        if (count($parts) !== 4) {
            throw new InvalidProposal($path, 'ai.errors.bad_event');
        }
        [$code, $side, $start, $end] = array_map('trim', $parts);

        $type = $this->types()[$code] ?? throw new InvalidProposal($path, 'ai.errors.unknown_event_type');
        $portSide = PortSide::tryFrom($side) ?? throw new InvalidProposal($path, 'ai.errors.bad_port_side');

        try {
            $startsAt = CarbonImmutable::createFromFormat('!Y-m-d H:i', $start, 'UTC');
            $endsAt = $end === '' ? null : CarbonImmutable::createFromFormat('!Y-m-d H:i', $end, 'UTC');
        } catch (Throwable) {
            throw new InvalidProposal($path, 'ai.errors.bad_time');
        }
        if (! $startsAt instanceof CarbonImmutable || ($end !== '' && ! $endsAt instanceof CarbonImmutable)) {
            throw new InvalidProposal($path, 'ai.errors.bad_time');
        }
        if ($endsAt !== null && $endsAt->lessThanOrEqualTo($startsAt)) {
            throw new InvalidProposal($path, 'ai.errors.period_backwards');
        }
        // A period type needs an end; a moment must not have one.
        if ($type->is_period && $endsAt === null) {
            throw new InvalidProposal($path, 'ai.errors.period_needs_end');
        }
        if (! $type->is_period && $endsAt !== null) {
            throw new InvalidProposal($path, 'ai.errors.moment_has_end');
        }

        return new ProposedSofEvent($type, $portSide, $startsAt, $endsAt);
    }

    /**
     * @throws InvalidProposal
     */
    public function normalise(string $path, string $value): string
    {
        if (! $this->has($path)) {
            throw new InvalidProposal($path, 'ai.errors.unknown_field');
        }

        return $this->decode($path, $value)->encode();
    }

    /**
     * How the proposal is described to the model: the codes it may use, and which of them are periods.
     */
    public function hint(): string
    {
        $moments = [];
        $periods = [];
        foreach ($this->types() as $code => $type) {
            $type->is_period ? $periods[] = $code : $moments[] = $code;
        }

        return 'point-in-time events: '.implode(', ', $moments).'. Periods (need both a start and an end): '.implode(', ', $periods).'.';
    }
}
