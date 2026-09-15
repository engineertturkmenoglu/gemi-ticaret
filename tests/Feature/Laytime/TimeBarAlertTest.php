<?php

declare(strict_types=1);

namespace Tests\Feature\Laytime;

use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Anomaly\Enums\AnomalySeverity;
use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\Actions\TransitionCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Cases\Notifications\ClaimTimeBarNotification;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Anomaly;
use App\Models\CaseFile;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TimeBarAlertTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $commercial;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['default_timezone' => 'Europe/Istanbul']);
        $this->commercial = $this->memberWithRole($this->atlas, SystemRole::CommercialManager);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);
        $this->operation = $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-TB', 'status' => OperationStatus::Completed, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function claim(ClaimDirection $direction, ?string $timeBar, ?User $owner): CaseFile
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(OpenCase::class)($this->commercial, $this->operation, new CaseData(
            type: CaseType::Demurrage, title: 'Demurrage OP-TB', currency: 'USD', counterparty: Counterparty::factory()->create(),
            owner: $owner, amountClaimed: '1500', timeBarOn: $timeBar !== null ? CarbonImmutable::parse($timeBar, 'UTC') : null, direction: $direction,
        )));
    }

    private function anomaly(AnomalyRule $rule): ?Anomaly
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => Anomaly::query()->where('rule', $rule)->active()->first());
    }

    #[Test]
    public function receivable_claims_alert_once_per_threshold_and_raise_exceptions_until_submitted(): void
    {
        Notification::fake();
        $case = $this->claim(ClaimDirection::Receivable, '2026-09-25', $this->commercial);

        $this->assertSame(AnomalySeverity::High, $this->anomaly(AnomalyRule::ClaimTimeBarApproaching)?->severity, '10 days left');

        $this->artisan('cargoflow:time-bar-alerts')->assertSuccessful();
        $this->artisan('cargoflow:time-bar-alerts')->assertSuccessful();
        Notification::assertSentToTimes($this->commercial, ClaimTimeBarNotification::class, 1);
        Notification::assertSentTo($this->commercial, ClaimTimeBarNotification::class, fn (ClaimTimeBarNotification $n) => $n->daysLeft === 10 && $n->reference === $case->reference && $n->companyId() === $this->atlas->id);

        // 22:00 UTC on 22 Sep is already the 23rd in Istanbul: 2 days left → the 3-day threshold.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-22 22:00:00', 'UTC'));
        $this->artisan('cargoflow:time-bar-alerts')->assertSuccessful();
        Notification::assertSentToTimes($this->commercial, ClaimTimeBarNotification::class, 2);
        Notification::assertSentTo($this->commercial, ClaimTimeBarNotification::class, fn (ClaimTimeBarNotification $n) => $n->daysLeft === 2);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-26 08:00:00', 'UTC'));
        $this->artisan('cargoflow:time-bar-alerts')->assertSuccessful();
        $this->artisan('cargoflow:detect-anomalies')->assertSuccessful();
        Notification::assertSentToTimes($this->commercial, ClaimTimeBarNotification::class, 3);
        $this->assertSame(AnomalySeverity::Critical, $this->anomaly(AnomalyRule::ClaimTimeBarMissed)?->severity);
        $this->assertNull($this->anomaly(AnomalyRule::ClaimTimeBarApproaching));

        // Submitted late but submitted: no further alerts, the exception resolves.
        $this->tenant()->runForCompany($this->atlas, fn () => app(TransitionCase::class)($this->commercial, $case, CaseStatus::Submitted, 'Submitted late with owners\' consent'));
        $this->artisan('cargoflow:time-bar-alerts')->assertSuccessful();
        Notification::assertSentToTimes($this->commercial, ClaimTimeBarNotification::class, 3);
        $this->assertNull($this->anomaly(AnomalyRule::ClaimTimeBarMissed));
    }

    #[Test]
    public function without_an_owner_claim_managers_are_alerted_and_the_inbox_is_per_company(): void
    {
        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->claim(ClaimDirection::Receivable, '2026-09-16', null);

        $this->artisan('cargoflow:time-bar-alerts')->assertSuccessful();

        $this->assertSame(1, $this->commercial->notifications()->where('company_id', $this->atlas->id)->count());
        $this->assertSame(1, $finance->notifications()->count());
        $this->assertSame(0, $field->notifications()->count());
        $this->assertSame(0, $this->commercial->notifications()->where('company_id', Company::factory()->create()->id)->count());

        $this->actingAs($finance)->get('/cases')->assertOk()->assertSee('data-unread-count', false)->assertSee('data-time-bar-days="1"', false);
        $this->actingAs($finance)->get('/notifications')->assertOk()->assertSee('data-unread="1"', false)
            ->assertSee(__('notifications.time_bar_approaching', ['reference' => 'CASE-2026-0001', 'days_left' => 1, 'time_bar_on' => '16.09.2026']));
        $this->actingAs($finance)->post('/notifications/read')->assertRedirect('/notifications');
        $this->actingAs($finance)->get('/cases')->assertOk()->assertDontSee('data-unread-count', false);
    }

    #[Test]
    public function payable_claims_received_late_and_demurrage_without_time_bar_are_flagged(): void
    {
        $unknown = $this->claim(ClaimDirection::Receivable, null, $this->commercial);
        $this->assertSame([AnomalySeverity::Medium, $unknown->id], [$this->anomaly(AnomalyRule::ClaimTimeBarUnknown)?->severity, $this->anomaly(AnomalyRule::ClaimTimeBarUnknown)?->subject_id]);

        $late = $this->claim(ClaimDirection::Payable, '2026-09-10', $this->commercial);
        $this->tenant()->runForCompany($this->atlas, function () use ($late): void {
            $late->forceFill(['counterparty_id' => Counterparty::factory()->create()->id, 'amount_claimed' => '1500'])->save();
            app(TransitionCase::class)($this->commercial, $late, CaseStatus::Submitted);
        });
        $this->assertSame(AnomalySeverity::High, $this->anomaly(AnomalyRule::ClaimAfterTimeBar)?->severity);

        Notification::fake();
        $this->artisan('cargoflow:time-bar-alerts')->assertSuccessful();
        Notification::assertNothingSent();
    }
}
