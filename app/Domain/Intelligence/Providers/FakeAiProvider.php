<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Providers;

use App\Domain\Intelligence\Contracts\AiProvider;
use App\Domain\Intelligence\DTOs\AiCompletion;
use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Exceptions\AiUnavailable;

/**
 * A provider that answers from a queue of canned completions instead of calling anyone. Used by the
 * tests and by local development, so the propose/confirm flow can be exercised without a key.
 */
final class FakeAiProvider implements AiProvider
{
    /** @var list<AiCompletion|AiUnavailable> */
    private array $queue = [];

    /** @var list<AiPrompt> */
    public array $prompts = [];

    public function __construct(private readonly string $model = 'fake-1') {}

    public function answerWith(string $text, int $inputTokens = 1200, int $outputTokens = 260): self
    {
        $this->queue[] = new AiCompletion($text, $this->model, $inputTokens, $outputTokens, 'end_turn');

        return $this;
    }

    public function failWith(AiUnavailable $failure): self
    {
        $this->queue[] = $failure;

        return $this;
    }

    public function complete(AiPrompt $prompt): AiCompletion
    {
        $this->prompts[] = $prompt;
        $next = array_shift($this->queue) ?? new AiCompletion('No answer was queued for this prompt.', $this->model, 10, 10, 'end_turn');
        if ($next instanceof AiUnavailable) {
            throw $next;
        }

        return $next;
    }

    public function name(): string
    {
        return 'fake';
    }

    public function model(): string
    {
        return $this->model;
    }

    public function isConfigured(): bool
    {
        return true;
    }
}
