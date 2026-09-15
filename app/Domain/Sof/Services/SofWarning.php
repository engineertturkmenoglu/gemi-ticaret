<?php

declare(strict_types=1);

namespace App\Domain\Sof\Services;

final readonly class SofWarning
{
    /**
     * @param  array<string, string>  $replace
     * @param  list<string>  $eventUlids
     */
    public function __construct(
        public string $key,
        public array $replace = [],
        public array $eventUlids = [],
    ) {}

    public function message(): string
    {
        return __('sof.warnings.'.$this->key, $this->replace);
    }
}
