<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\DTOs;

/**
 * A document handed to the model for extraction: the bytes, their media type and the file name, base64 encoded
 * only at the moment of sending. Nothing is stored here — the bytes come from the document store and go
 * straight to the provider.
 */
final readonly class AiAttachment
{
    /** Media types a provider can be asked to read. */
    public const array SUPPORTED = ['application/pdf', 'image/png', 'image/jpeg', 'image/webp', 'text/plain'];

    public function __construct(
        public string $contents,
        public string $mediaType,
        public string $name,
    ) {}

    public static function supports(string $mediaType): bool
    {
        return in_array($mediaType, self::SUPPORTED, true);
    }

    public function isText(): bool
    {
        return $this->mediaType === 'text/plain';
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mediaType, 'image/');
    }

    public function base64(): string
    {
        return base64_encode($this->contents);
    }
}
