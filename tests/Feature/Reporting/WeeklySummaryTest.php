<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reporting\Mail\WeeklySummaryMail;
use App\Domain\Reporting\Services\WeeklySummaryReport;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Operation;
use App\Models\Port;
use App\Models\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use DateTimeZone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The owner's Monday letter: last week against the week before, sent once at 07:00 local on Monday to the readers
 * who hold the executive view — in their own language, with money only for those who may see money.
 */
final class WeeklySummaryTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        // Monday 19 October 2026, 07:30 in Istanbul.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-19 04:30:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD', 'default_timezone' => 'Europe/Istanbul', 'default_locale' => 'en']);
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);
        $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): void {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-WEEK', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();
            $load = app(RecordTruckLoad::class);
            $arrive = app(RecordTruckArrival::class);
            // Two trips last week (12–18 Oct), one the week before.
            foreach ([['31 AL 1', '2026-10-13 06:00'], ['31 AL 2', '2026-10-16 06:00'], ['31 AL 3', '2026-10-08 06:00']] as [$plate, $at]) {
                $leg = $load($this->owner, $operation, new TruckLoadData($plate, WeighbridgeReading::from(null, null, '30', UnitOfMeasure::MetricTonne), CarbonImmutable::parse($at, 'UTC')));
                $arrive($this->owner, $leg, new TruckArrivalData(WeighbridgeReading::from(null, null, '29.9', UnitOfMeasure::MetricTonne), CarbonImmutable::parse($at, 'UTC')->addHours(3)));
            }
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function last_week_is_monday_to_monday_in_the_company_clock(): void
    {
        [$from, $to] = WeeklySummaryReport::lastWeek(CarbonImmutable::now('UTC'), new DateTimeZone('Europe/Istanbul'));
        $this->assertSame(['2026-10-11 21:00', '2026-10-18 21:00'], [$from->format('Y-m-d H:i'), $to->format('Y-m-d H:i')]);

        $summary = $this->tenant()->runForCompany($this->atlas, fn () => app(WeeklySummaryReport::class)->for($this->atlas, CarbonImmutable::now('UTC')));
        $this->assertSame([2, 1], [$summary['trips'], $summary['tripsBefore']]);
        $this->assertSame('59800.000', $summary['delivered']->toStorage());
    }

    #[Test]
    public function the_executive_readers_get_it_once_in_their_language_with_money_only_where_allowed(): void
    {
        Mail::fake();
        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $viewOnly = $this->memberWithRole($this->atlas, $this->customRole([Permission::DashboardExecutive, Permission::OperationsView]));
        $this->tenant()->runAsSystem(fn () => $executive->forceFill(['locale' => 'tr'])->save());

        $this->artisan('cargoflow:weekly-summary')->assertSuccessful();

        Mail::assertSentCount(3);
        Mail::assertSent(WeeklySummaryMail::class, fn (WeeklySummaryMail $mail) => $mail->hasTo($this->owner->email) && $mail->showMoney && $mail->locale === 'en');
        Mail::assertSent(WeeklySummaryMail::class, fn (WeeklySummaryMail $mail) => $mail->hasTo($executive->email) && $mail->locale === 'tr');
        Mail::assertSent(WeeklySummaryMail::class, fn (WeeklySummaryMail $mail) => $mail->hasTo($viewOnly->email) && ! $mail->showMoney);
        Mail::assertNotSent(WeeklySummaryMail::class, fn (WeeklySummaryMail $mail) => $mail->hasTo($operations->email));

        // The hourly run later on the same Monday finds the week already sent.
        $this->artisan('cargoflow:weekly-summary')->assertSuccessful();
        Mail::assertSentCount(3);

        // The letter itself reads the week; money appears only in the copy that may carry it.
        $owner = Mail::sent(WeeklySummaryMail::class, fn (WeeklySummaryMail $mail) => $mail->hasTo($this->owner->email))->first();
        $restricted = Mail::sent(WeeklySummaryMail::class, fn (WeeklySummaryMail $mail) => $mail->hasTo($viewOnly->email))->first();
        $this->assertNotNull($owner);
        $this->assertNotNull($restricted);
        $owner->assertSeeInHtml('OP-WEEK')->assertSeeInHtml(__('weekly.result'));
        $restricted->assertSeeInHtml('OP-WEEK')->assertDontSeeInHtml(__('weekly.result'));
    }

    #[Test]
    public function outside_monday_seven_nothing_is_sent_unless_asked_for_now(): void
    {
        Mail::fake();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-19 09:00:00', 'UTC')); // Monday 12:00 in Istanbul

        $this->artisan('cargoflow:weekly-summary')->expectsOutputToContain('not due')->assertSuccessful();
        Mail::assertNothingSent();

        $this->artisan('cargoflow:weekly-summary --now')->assertSuccessful();
        Mail::assertSentCount(1);
    }

    #[Test]
    public function another_company_receives_nothing_of_this_one(): void
    {
        Mail::fake();
        $rival = Company::factory()->create(['reporting_currency' => 'USD', 'default_timezone' => 'Europe/Istanbul']);
        $rivalOwner = $this->memberWithRole($rival, SystemRole::Owner);

        $this->artisan('cargoflow:weekly-summary')->assertSuccessful();

        Mail::assertSent(WeeklySummaryMail::class, fn (WeeklySummaryMail $mail) => $mail->hasTo($rivalOwner->email) && $mail->summary['company']->is($rival) && $mail->summary['trips'] === 0);
        Mail::assertNotSent(WeeklySummaryMail::class, fn (WeeklySummaryMail $mail) => $mail->hasTo($rivalOwner->email) && $mail->summary['company']->is($this->atlas));
    }

    /**
     * @param  list<Permission>  $permissions
     */
    private function customRole(array $permissions): Role
    {
        return $this->tenant()->runForCompany($this->atlas, function () use ($permissions): Role {
            $role = new Role(['name' => 'Board observer', 'guard_name' => 'web']);
            $role->forceFill(['company_id' => $this->atlas->id, 'is_system' => false])->save();
            $role->syncPermissions(array_map(static fn (Permission $p): string => $p->value, $permissions));

            return $role;
        });
    }
}
