<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\ValueObjects;

use App\Domain\Reconciliation\Enums\DataConfidence;

/**
 * One deterministic figure handed to a model, already formatted and labelled, with the id the answer has
 * to cite and the confidence the record carries. A fact with a null value is a stated gap: the model is
 * told the figure is missing so it can say so instead of inventing one.
 */
final readonly class Fact
{
    public function __construct(
        public string $id,
        public string $key,
        public string $label,
        public ?string $value,
        public ?DataConfidence $confidence = null,
        public ?string $note = null,
    ) {}

    public function isMissing(): bool
    {
        return $this->value === null;
    }

    public function line(): string
    {
        $line = "[{$this->id}] {$this->label}: ".($this->value ?? '(not recorded)');
        if ($this->confidence !== null) {
            $line .= ' (confidence: '.$this->confidence->value.')';
        }

        return $this->note !== null ? $line.' — '.$this->note : $line;
    }
}
