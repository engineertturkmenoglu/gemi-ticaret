<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Services;

use App\Domain\Intelligence\Contracts\AiProvider;
use App\Domain\Intelligence\DTOs\AiAnswer;
use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Enums\AiStatus;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Models\AiInteraction;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * The only way into a provider. It decides whether a call may happen at all (feature switched on, provider
 * configured, this month's budget not spent), measures it, prices it and records it against the tenant —
 * including the failures, so nobody has to guess why a feature went quiet.
 *
 * Authorisation belongs to the caller: the gateway never checks permissions, it records who asked.
 */
final readonly class AiGateway
{
    public function __construct(
        private AiProvider $provider,
        private TenantContext $tenant,
        private Config $config,
    ) {}

    public function isEnabled(): bool
    {
        return (bool) $this->config->get('cargoflow.ai.enabled', false) && $this->provider->isConfigured();
    }

    public function provider(): AiProvider
    {
        return $this->provider;
    }

    /**
     * @throws AiUnavailable
     */
    public function ask(?User $actor, AiPrompt $prompt): AiAnswer
    {
        if (! (bool) $this->config->get('cargoflow.ai.enabled', false)) {
            throw AiUnavailable::disabled();
        }
        if (! $this->provider->isConfigured()) {
            throw AiUnavailable::notConfigured();
        }

        $budget = BigDecimal::of((string) $this->config->get('cargoflow.ai.monthly_budget_usd', '0'));
        if ($budget->isPositive() && $this->spentThisMonth()->isGreaterThanOrEqualTo($budget)) {
            $refused = new AiUnavailable('ai.errors.budget', $budget->toScale(2, RoundingMode::HalfUp)->toString());
            $this->record($actor, $prompt, AiStatus::Refused, 0, 0, 0, $refused);

            throw $refused;
        }

        $startedAt = hrtime(true);
        try {
            $completion = $this->provider->complete($prompt);
        } catch (AiUnavailable $failure) {
            $this->record($actor, $prompt, AiStatus::Failed, 0, 0, $this->elapsed($startedAt), $failure);

            throw $failure;
        }

        $interaction = $this->record(
            $actor, $prompt, AiStatus::Succeeded, $completion->inputTokens, $completion->outputTokens, $this->elapsed($startedAt),
            null, $completion->model,
        );

        return new AiAnswer($completion->text, $interaction);
    }

    /**
     * Month to date, in the company's own calendar month.
     */
    public function spentThisMonth(): BigDecimal
    {
        return BigDecimal::of((string) AiInteraction::query()->since($this->monthStart())->sum('cost_usd'));
    }

    public function monthStart(): CarbonImmutable
    {
        $company = $this->tenant->company();
        $timezone = $company !== null ? $company->default_timezone : 'UTC';

        return CarbonImmutable::now($timezone)->startOfMonth()->setTimezone('UTC');
    }

    /**
     * What a call of this size costs, from the configured price per million tokens.
     */
    public function price(int $inputTokens, int $outputTokens): BigDecimal
    {
        $prices = (array) $this->config->get('cargoflow.ai.prices', []);
        $input = BigDecimal::of((string) ($prices['input_per_mtok'] ?? '0'));
        $output = BigDecimal::of((string) ($prices['output_per_mtok'] ?? '0'));

        return $input->multipliedBy($inputTokens)->plus($output->multipliedBy($outputTokens))
            ->dividedBy(1_000_000, 6, RoundingMode::HalfUp);
    }

    private function record(
        ?User $actor,
        AiPrompt $prompt,
        AiStatus $status,
        int $inputTokens,
        int $outputTokens,
        int $latencyMs,
        ?AiUnavailable $failure = null,
        ?string $model = null,
    ): AiInteraction {
        $interaction = new AiInteraction;
        $interaction->forceFill([
            'company_id' => $this->tenant->requireCompany()->id,
            'user_id' => $actor?->id,
            'purpose' => $prompt->purpose,
            'status' => $status,
            'provider' => $this->provider->name(),
            'model' => $model ?? $this->provider->model(),
            'prompt_version' => $prompt->version,
            'locale' => $prompt->locale ?? app()->getLocale(),
            'subject_type' => $prompt->subject?->getMorphClass(),
            'subject_id' => $prompt->subject?->getKey(),
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'cost_usd' => $this->price($inputTokens, $outputTokens)->toScale(6, RoundingMode::HalfUp)->toString(),
            'latency_ms' => $latencyMs,
            'error_key' => $failure?->reasonKey,
            'error_detail' => $failure?->detail !== null ? mb_substr($failure->detail, 0, 500) : null,
        ])->save();

        return $interaction;
    }

    private function elapsed(float|int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
