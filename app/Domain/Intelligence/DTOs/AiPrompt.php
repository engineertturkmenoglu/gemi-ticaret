<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\DTOs;

use App\Domain\Intelligence\Enums\AiPurpose;
use Illuminate\Database\Eloquent\Model;

/**
 * One request to a provider. `version` is the prompt version: it is logged with the answer, so an
 * answer can always be tied to the wording that produced it.
 */
final readonly class AiPrompt
{
    public function __construct(
        public AiPurpose $purpose,
        public string $version,
        public string $system,
        public string $user,
        public int $maxTokens = 1024,
        public ?AiAttachment $attachment = null,
        public ?Model $subject = null,
        public ?string $locale = null,
    ) {}
}
