<?php

declare(strict_types=1);

namespace App\Domain\Operation\Services;

use App\Domain\Operation\Enums\OperationStatus;

final readonly class TransitionCheck
{
    /**
     * @param  list<string>  $blockers  translation keys explaining why the transition cannot happen yet
     */
    public function __construct(
        public OperationStatus $to,
        public array $blockers,
        public bool $requiresReason,
    ) {}

    public function allowed(): bool
    {
        return $this->blockers === [];
    }
}
