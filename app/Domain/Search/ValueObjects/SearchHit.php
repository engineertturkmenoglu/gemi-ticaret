<?php

declare(strict_types=1);

namespace App\Domain\Search\ValueObjects;

/**
 * One thing found: what kind it is, what it is called, the line that tells it apart, and where it is.
 */
final readonly class SearchHit
{
    public function __construct(
        public string $type,
        public string $title,
        public string $subtitle,
        public string $url,
    ) {}
}
