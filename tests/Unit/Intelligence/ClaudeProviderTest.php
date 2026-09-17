<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence;

use App\Domain\Intelligence\DTOs\AiAttachment;
use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\Providers\ClaudeProvider;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The provider is a thin, honest adapter: the key travels in a header, the answer's text blocks are joined,
 * the provider's own token counts are kept, and every other outcome becomes AiUnavailable rather than a
 * half-answer.
 */
final class ClaudeProviderTest extends TestCase
{
    private function prompt(): AiPrompt
    {
        return new AiPrompt(AiPurpose::ExplainOperation, 'explain@1', 'You explain figures.', 'Explain OP-1.', maxTokens: 256);
    }

    private function provider(Http $http, string $key = 'sk-test-123', string $model = 'claude-sonnet-5'): ClaudeProvider
    {
        return new ClaudeProvider($http, $key, $model, 'https://api.anthropic.test', '2023-06-01', 5, 1);
    }

    #[Test]
    public function it_sends_the_prompt_and_keeps_the_providers_own_metering(): void
    {
        $http = new Http;
        $http->fake(['*' => $http->response([
            'model' => 'claude-sonnet-5-20260401',
            'stop_reason' => 'end_turn',
            'content' => [['type' => 'thinking', 'thinking' => 'ignored'], ['type' => 'text', 'text' => 'The operation '], ['type' => 'text', 'text' => 'is on demurrage.']],
            'usage' => ['input_tokens' => 4213, 'output_tokens' => 318],
        ])]);

        $completion = $this->provider($http)->complete($this->prompt());

        $this->assertSame(['The operation is on demurrage.', 'claude-sonnet-5-20260401', 4213, 318, 'end_turn'], [
            $completion->text, $completion->model, $completion->inputTokens, $completion->outputTokens, $completion->stopReason,
        ]);

        $http->assertSent(function (Request $request): bool {
            $body = $request->data();

            return $request->url() === 'https://api.anthropic.test/v1/messages'
                && $request->hasHeader('x-api-key', 'sk-test-123')
                && $request->hasHeader('anthropic-version', '2023-06-01')
                && $body['model'] === 'claude-sonnet-5'
                && $body['max_tokens'] === 256
                && $body['system'] === 'You explain figures.'
                && $body['messages'] === [['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Explain OP-1.']]]];
        });
    }

    #[Test]
    public function an_attached_document_is_sent_as_its_own_block_before_the_instructions(): void
    {
        $http = new Http;
        $http->fake(['*' => $http->response([
            'model' => 'claude-sonnet-5', 'content' => [['type' => 'text', 'text' => '{"fields":[]}']],
            'usage' => ['input_tokens' => 9000, 'output_tokens' => 20],
        ])]);

        $pdf = new AiAttachment('%PDF-1.4 charter party', 'application/pdf', 'cp.pdf');
        $this->provider($http)->complete(new AiPrompt(AiPurpose::ExtractContract, 'contract-terms@1', 'You extract.', 'Read it.', attachment: $pdf));

        $http->assertSent(function (Request $request) use ($pdf): bool {
            $content = $request->data()['messages'][0]['content'];

            return $content[0] === ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $pdf->base64()]]
                && $content[1] === ['type' => 'text', 'text' => 'Read it.'];
        });

        // Plain text goes as text rather than as base64 nobody can read in a log.
        $text = new Http;
        $text->fake(['*' => $text->response(['content' => [['type' => 'text', 'text' => 'ok']], 'usage' => ['input_tokens' => 1, 'output_tokens' => 1]])]);
        $this->provider($text)->complete(new AiPrompt(AiPurpose::ExtractContract, 'contract-terms@1', 'You extract.', 'Read it.',
            attachment: new AiAttachment('Laytime: 72 hours.', 'text/plain', 'cp.txt')));
        $text->assertSent(fn (Request $request): bool => $request->data()['messages'][0]['content'][0]
            === ['type' => 'text', 'text' => "Document cp.txt:\nLaytime: 72 hours."]);
    }

    #[Test]
    public function a_missing_key_never_reaches_the_network(): void
    {
        $http = new Http;
        $http->fake();
        $provider = $this->provider($http, key: '  ');

        $this->assertFalse($provider->isConfigured());
        $this->expectExceptionObject(AiUnavailable::notConfigured());
        try {
            $provider->complete($this->prompt());
        } finally {
            $http->assertNothingSent();
        }
    }

    #[Test]
    public function an_error_response_and_an_empty_answer_both_become_unavailable(): void
    {
        $http = new Http;
        $http->fake(['*' => $http->response(['error' => ['message' => 'overloaded_error']], 529)]);
        try {
            $this->provider($http)->complete($this->prompt());
            $this->fail('An error response must not be treated as an answer.');
        } catch (AiUnavailable $failure) {
            $this->assertSame('ai.errors.transport', $failure->reasonKey);
            $this->assertStringContainsString('529', (string) $failure->detail);
            $this->assertStringContainsString('overloaded_error', (string) $failure->detail);
        }

        $blank = new Http;
        $blank->fake(['*' => $blank->response(['content' => [['type' => 'text', 'text' => "  \n"]], 'usage' => ['input_tokens' => 10, 'output_tokens' => 0]])]);
        try {
            $this->provider($blank)->complete($this->prompt());
            $this->fail('An empty answer is not an answer.');
        } catch (AiUnavailable $failure) {
            $this->assertSame('ai.errors.empty', $failure->reasonKey);
        }
    }
}
