<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Services;

use App\Domain\Integrations\Enums\IntegrationOutcome;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Models\IntegrationCall;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

/**
 * Records every outbound call, successful or not, so "the figures stopped updating" is always answerable from
 * the screen instead of from the server logs.
 */
final readonly class IntegrationLog
{
    public function __construct(private TenantContext $tenant) {}

    public function record(
        string $integration,
        string $provider,
        string $operation,
        IntegrationOutcome $outcome,
        ?string $subject = null,
        int $items = 0,
        int $latencyMs = 0,
        ?IntegrationUnavailable $failure = null,
        ?User $actor = null,
        bool $platform = false,
    ): IntegrationCall {
        $companyId = $platform ? null : $this->tenant->companyId();

        // Platform work has no tenant, and a company call must not depend on one being resolved at the time
        // the log is written — the company is on the row either way.
        return $this->tenant->runAsSystem(function () use ($companyId, $integration, $provider, $operation, $outcome, $subject, $items, $latencyMs, $failure, $actor): IntegrationCall {
            $call = new IntegrationCall;
            $call->forceFill([
                'company_id' => $companyId,
                'user_id' => $actor?->id,
                'integration' => $integration,
                'provider' => $provider,
                'operation' => $operation,
                'outcome' => $outcome,
                'subject' => $subject,
                'items' => $items,
                'latency_ms' => $latencyMs,
                'error_key' => $failure?->reasonKey,
                'error_detail' => $failure?->detail !== null ? mb_substr($failure->detail, 0, 500) : null,
            ])->save();

            return $call;
        });
    }
}
