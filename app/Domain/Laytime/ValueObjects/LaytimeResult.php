<?php

declare(strict_types=1);

namespace App\Domain\Laytime\ValueObjects;

use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use Carbon\CarbonImmutable;
use JsonSerializable;

final readonly class LaytimeResult implements JsonSerializable
{
    /**
     * @param  list<LaytimeSegment>  $segments
     * @param  list<string>  $notes
     */
    public function __construct(
        public string $engineVersion,
        public ReconciliationStage $stage,
        public CarbonImmutable $laytimeCommencedAt,
        public CarbonImmutable $endedAt,
        public int $allowedMinutes,
        public int $usedMinutes,
        public int $exceptedMinutes,
        public int $remainingMinutes,
        public ?CarbonImmutable $laytimeExpiredAt,
        public int $demurrageMinutes,
        public int $despatchMinutes,
        public ?Money $demurrage,
        public ?Money $despatch,
        public DataConfidence $confidence,
        public array $segments,
        public array $notes,
        public string $inputHash,
    ) {}

    public function isOnDemurrage(): bool
    {
        return $this->laytimeExpiredAt !== null;
    }

    public function fingerprint(): string
    {
        return hash('sha256', json_encode($this->jsonSerialize(), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'engine_version' => $this->engineVersion,
            'stage' => $this->stage->value,
            'laytime_commenced_at' => $this->laytimeCommencedAt->toIso8601ZuluString(),
            'ended_at' => $this->endedAt->toIso8601ZuluString(),
            'allowed_minutes' => $this->allowedMinutes,
            'used_minutes' => $this->usedMinutes,
            'excepted_minutes' => $this->exceptedMinutes,
            'remaining_minutes' => $this->remainingMinutes,
            'laytime_expired_at' => $this->laytimeExpiredAt?->toIso8601ZuluString(),
            'demurrage_minutes' => $this->demurrageMinutes,
            'despatch_minutes' => $this->despatchMinutes,
            'demurrage' => $this->demurrage?->jsonSerialize(),
            'despatch' => $this->despatch?->jsonSerialize(),
            'confidence' => $this->confidence->value,
            'segments' => array_map(fn (LaytimeSegment $s) => $s->toArray(), $this->segments),
            'notes' => $this->notes,
            'input_hash' => $this->inputHash,
        ];
    }
}
