<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Intelligence\Contracts\AiProvider;
use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Enums\AiStatus;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\Providers\FakeAiProvider;
use App\Domain\Intelligence\Providers\NullAiProvider;
use App\Domain\Intelligence\Services\AiGateway;
use App\Models\AiInteraction;
use App\Models\Company;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The gateway is the only door to a provider: it decides whether a call may happen, meters it and records it —
 * failures included. With AI switched off, nothing is called and nothing is logged.
 */
final class AiGatewayTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->atlas = Company::factory()->create(['default_timezone' => 'Europe/Istanbul']);
        $this->admin = $this->memberWithRole($this->atlas, SystemRole::Administrator);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function enable(FakeAiProvider $provider, string $budget = '50'): void
    {
        config(['cargoflow.ai.enabled' => true, 'cargoflow.ai.monthly_budget_usd' => $budget]);
        $this->app->instance(AiProvider::class, $provider);
    }

    private function prompt(AiPurpose $purpose = AiPurpose::ConnectionTest): AiPrompt
    {
        return new AiPrompt($purpose, 'test@1', 'You are a test.', 'Say OK.', maxTokens: 32);
    }

    private function gateway(): AiGateway
    {
        return $this->app->make(AiGateway::class);
    }

    #[Test]
    public function with_ai_switched_off_nothing_is_called_and_nothing_is_logged(): void
    {
        config(['cargoflow.ai.enabled' => false]);
        $this->app->instance(AiProvider::class, new NullAiProvider);

        $this->tenant()->runForCompany($this->atlas, function (): void {
            $gateway = $this->gateway();
            $this->assertFalse($gateway->isEnabled());

            try {
                $gateway->ask($this->admin, $this->prompt());
                $this->fail('A disabled provider must not answer.');
            } catch (AiUnavailable $failure) {
                $this->assertSame('ai.errors.disabled', $failure->reasonKey);
            }

            $this->assertSame(0, AiInteraction::query()->count(), 'A call that never happened is not logged.');
        });

        $this->actingAs($this->admin)->get('/settings/ai')->assertOk()
            ->assertSee('data-ai-state="off"', false)
            ->assertSee(__('ai.disabled_help'))
            ->assertSee(__('ai.no_usage'));
    }

    #[Test]
    public function an_answered_call_is_metered_priced_and_recorded_against_the_tenant(): void
    {
        $provider = (new FakeAiProvider('fake-sonnet'))->answerWith('OK', inputTokens: 1200, outputTokens: 260);
        $this->enable($provider);

        $answer = $this->tenant()->runForCompany($this->atlas, fn () => $this->gateway()->ask($this->admin, $this->prompt(AiPurpose::ExplainOperation)));

        // 1,200 input at 3 USD/Mtok = 0.0036; 260 output at 15 = 0.0039; together 0.0075.
        $this->assertSame('OK', $answer->text);
        $this->assertSame(['0.007500', 1200, 260, AiStatus::Succeeded, 'fake', 'fake-sonnet', 'test@1'], [
            $answer->interaction->cost_usd, $answer->interaction->input_tokens, $answer->interaction->output_tokens,
            $answer->interaction->status, $answer->interaction->provider, $answer->interaction->model, $answer->interaction->prompt_version,
        ]);
        $this->assertSame([$this->atlas->id, $this->admin->id, AiPurpose::ExplainOperation], [
            $answer->interaction->company_id, $answer->interaction->user_id, $answer->interaction->purpose,
        ]);
        $this->assertSame('0.007500', $this->tenant()->runForCompany($this->atlas, fn () => $this->gateway()->spentThisMonth()->toScale(6)->toString()));
        $this->assertCount(1, $provider->prompts);
    }

    #[Test]
    public function a_provider_failure_is_recorded_with_its_reason_and_never_swallowed(): void
    {
        $provider = (new FakeAiProvider)->failWith(AiUnavailable::transport('HTTP 529 overloaded'));
        $this->enable($provider);

        $this->tenant()->runForCompany($this->atlas, function (): void {
            try {
                $this->gateway()->ask($this->admin, $this->prompt());
                $this->fail('A transport failure must reach the caller.');
            } catch (AiUnavailable $failure) {
                $this->assertSame(['ai.errors.transport', 'HTTP 529 overloaded'], [$failure->reasonKey, $failure->detail]);
            }

            $logged = AiInteraction::query()->sole();
            $this->assertSame([AiStatus::Failed, 'ai.errors.transport', 'HTTP 529 overloaded', '0.000000'], [
                $logged->status, $logged->error_key, $logged->error_detail, $logged->cost_usd,
            ]);
        });

        $this->actingAs($this->admin)->get('/settings/ai')->assertOk()
            ->assertSee(__('ai.errors.transport', ['detail' => 'HTTP 529 overloaded']))
            ->assertSee(__('ai.statuses.failed'));
    }

    #[Test]
    public function the_monthly_budget_stops_further_calls_and_says_so(): void
    {
        $provider = (new FakeAiProvider)->answerWith('OK', inputTokens: 1_000_000, outputTokens: 0);
        $this->enable($provider, budget: '5');

        $this->tenant()->runForCompany($this->atlas, function () use ($provider): void {
            // 1,000,000 input tokens at 3 USD/Mtok = 3.00 — still inside a 5 USD budget.
            $this->gateway()->ask($this->admin, $this->prompt());
            $provider->answerWith('OK', inputTokens: 1_000_000, outputTokens: 0);
            $this->gateway()->ask($this->admin, $this->prompt());
            $this->assertSame('6.000000', $this->gateway()->spentThisMonth()->toScale(6)->toString());

            $provider->answerWith('OK');
            try {
                $this->gateway()->ask($this->admin, $this->prompt());
                $this->fail('Past the budget nothing may be sent.');
            } catch (AiUnavailable $failure) {
                $this->assertSame(['ai.errors.budget', '5.00'], [$failure->reasonKey, $failure->detail]);
            }

            $this->assertSame(2, $provider->prompts === [] ? 0 : count($provider->prompts), 'The third prompt never reached the provider.');
            $refused = AiInteraction::query()->where('status', AiStatus::Refused)->sole();
            $this->assertSame(['ai.errors.budget', '0.000000'], [$refused->error_key, $refused->cost_usd]);
        });
    }

    #[Test]
    public function the_connection_test_needs_settings_rights_and_the_log_stays_inside_the_tenant(): void
    {
        $provider = (new FakeAiProvider('fake-sonnet'))->answerWith('OK', inputTokens: 12, outputTokens: 2);
        $this->enable($provider);

        // Anyone who may use AI can read the log; only company settings may spend on a test.
        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);
        $this->actingAs($finance)->get('/settings/ai')->assertOk()->assertDontSee('data-ai-test', false);
        $this->actingAs($finance)->post('/settings/ai/test')->assertForbidden();

        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get('/settings/ai')->assertForbidden();

        $this->actingAs($this->admin)->from('/settings/ai')->post('/settings/ai/test')
            ->assertRedirect('/settings/ai')
            ->assertSessionHas('status', __('ai.flash.tested', ['model' => 'fake-sonnet', 'answer' => 'OK', 'ms' => 0]));
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(AiPurpose::ConnectionTest, AiInteraction::query()->sole()->purpose));

        // A failure is shown on the page, not swallowed into a success message.
        $provider->failWith(AiUnavailable::notConfigured());
        $this->actingAs($this->admin)->from('/settings/ai')->post('/settings/ai/test')
            ->assertRedirect('/settings/ai')->assertSessionHasErrors(['ai' => __('ai.errors.not_configured')]);

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get('/settings/ai')->assertOk()->assertSee(__('ai.no_usage'));
        $this->tenant()->runForCompany($rival, fn () => $this->assertSame(0, AiInteraction::query()->count()));
    }
}
