<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Providers;

use App\Domain\Intelligence\Contracts\AiProvider;
use App\Domain\Intelligence\DTOs\AiCompletion;
use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use Illuminate\Http\Client\Factory as Http;
use Throwable;

/**
 * Claude via the Anthropic messages API. The key and model come from config (environment), never
 * from code, and no tenant data is ever put in a URL or a log line by this class.
 */
final readonly class ClaudeProvider implements AiProvider
{
    public function __construct(
        private Http $http,
        private string $apiKey,
        private string $model,
        private string $baseUrl = 'https://api.anthropic.com',
        private string $apiVersion = '2023-06-01',
        private int $timeout = 60,
        private int $attempts = 2,
    ) {}

    public function complete(AiPrompt $prompt): AiCompletion
    {
        if (! $this->isConfigured()) {
            throw AiUnavailable::notConfigured();
        }

        try {
            $response = $this->http
                ->withHeaders(['x-api-key' => $this->apiKey, 'anthropic-version' => $this->apiVersion])
                ->timeout($this->timeout)
                ->retry($this->attempts, 500, throw: false)
                ->post($this->baseUrl.'/v1/messages', [
                    'model' => $this->model,
                    'max_tokens' => $prompt->maxTokens,
                    'system' => $prompt->system,
                    'messages' => [['role' => 'user', 'content' => $this->content($prompt)]],
                ]);
        } catch (Throwable $e) {
            throw AiUnavailable::transport($e->getMessage());
        }

        if ($response->failed()) {
            // The provider's own message, not our data: safe to carry into the log.
            throw AiUnavailable::transport('HTTP '.$response->status().' '.(string) $response->json('error.message', ''));
        }

        $text = '';
        foreach ((array) $response->json('content', []) as $block) {
            if (is_array($block) && ($block['type'] ?? null) === 'text') {
                $text .= (string) ($block['text'] ?? '');
            }
        }
        if (trim($text) === '') {
            throw AiUnavailable::empty();
        }

        return new AiCompletion(
            text: trim($text),
            model: (string) $response->json('model', $this->model),
            inputTokens: (int) $response->json('usage.input_tokens', 0),
            outputTokens: (int) $response->json('usage.output_tokens', 0),
            stopReason: $response->json('stop_reason') !== null ? (string) $response->json('stop_reason') : null,
        );
    }

    /**
     * The user turn: the attached document first (so the instructions that follow refer to it), then the text.
     *
     * @return list<array<string, mixed>>
     */
    private function content(AiPrompt $prompt): array
    {
        $blocks = [];
        $attachment = $prompt->attachment;

        if ($attachment !== null) {
            $blocks[] = match (true) {
                $attachment->isText() => ['type' => 'text', 'text' => 'Document '.$attachment->name.":\n".$attachment->contents],
                $attachment->isImage() => ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $attachment->mediaType, 'data' => $attachment->base64()]],
                default => ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => $attachment->mediaType, 'data' => $attachment->base64()]],
            };
        }

        $blocks[] = ['type' => 'text', 'text' => $prompt->user];

        return $blocks;
    }

    public function name(): string
    {
        return 'claude';
    }

    public function model(): string
    {
        return $this->model;
    }

    public function isConfigured(): bool
    {
        return trim($this->apiKey) !== '' && trim($this->model) !== '';
    }
}
