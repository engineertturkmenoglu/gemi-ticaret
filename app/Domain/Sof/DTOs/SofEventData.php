<?php

declare(strict_types=1);

namespace App\Domain\Sof\DTOs;

use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Enums\PortSide;
use App\Models\Document;
use App\Models\SofEventType;
use Carbon\CarbonImmutable;

final readonly class SofEventData
{
    /**
     * @param  CarbonImmutable  $occurredAt  UTC
     * @param  CarbonImmutable|null  $endedAt  UTC
     */
    public function __construct(
        public SofEventType $type,
        public PortSide $portSide,
        public CarbonImmutable $occurredAt,
        public ?CarbonImmutable $endedAt,
        public DataConfidence $confidence,
        public ?Document $sourceDocument = null,
        public ?string $remarks = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function attributes(): array
    {
        return [
            'sof_event_type_id' => $this->type->id,
            'port_side' => $this->portSide,
            'occurred_at' => $this->occurredAt,
            'ended_at' => $this->endedAt,
            'confidence' => $this->confidence,
            'source_document_id' => $this->sourceDocument?->id,
            'remarks' => $this->remarks,
        ];
    }
}
