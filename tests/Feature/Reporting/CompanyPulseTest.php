<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reporting\Enums\ReportingPeriod;
use App\Domain\Reporting\Services\CompanyPulseReport;
use App\Domain\Reporting\ValueObjects\CompanyPulse;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Operation;
use App\Models\OperationStatusChange;
use App\Models\Port;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The owner's home page: how much work the company finished in a window, how much it is carrying now,
 * and how much cargo actually reached the site — with money only for someone who may see money.
 */
final class CompanyPulseTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        // Mid-month, so "this month" and "the month before" are both unambiguous.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['default_timezone' => 'UTC', 'reporting_currency' => 'USD']);
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        $this->tenant()->runForCompany($this->atlas, function (): void {
            // One job finished this month with two trucks, one finished in August, one still discharging.
            $this->finished('OP-SEP', CarbonImmutable::parse('2026-09-12 09:00', 'UTC'), ['31', '30']);
            // The 12th of August mirrors the 12th of September: the comparison is month-to-date, so a
            // job finished on the 20th of last month would not count against a window that ends on the 17th.
            $this->finished('OP-AUG', CarbonImmutable::parse('2026-08-12 09:00', 'UTC'), ['28']);
            $this->operation('OP-NOW', OperationStatus::Discharging);
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operation(string $reference, OperationStatus $status): Operation
    {
        $operation = new Operation([
            'commodity_id' => Commodity::query()->withoutGlobalScopes()->where('name', 'Steam coal')->sole()->id,
            'load_port_id' => Port::query()->withoutGlobalScopes()->where('unlocode', 'ITTAR')->sole()->id,
            'discharge_port_id' => Port::query()->withoutGlobalScopes()->where('unlocode', 'TRISK')->sole()->id,
        ]);
        $operation->forceFill(['reference' => $reference, 'status' => $status, 'status_changed_at' => now()])->save();

        return $operation;
    }

    /**
     * @param  list<string>  $tonnes  one truck each, weighed out and delivered on the day it finished
     */
    private function finished(string $reference, CarbonImmutable $completedAt, array $tonnes): Operation
    {
        $operation = $this->operation($reference, OperationStatus::Completed);

        $change = new OperationStatusChange;
        $change->forceFill([
            'operation_id' => $operation->id,
            'from_status' => OperationStatus::Discharging,
            'to_status' => OperationStatus::Completed,
            'changed_by_user_id' => $this->owner->id,
            'changed_at' => $completedAt,
        ])->save();

        foreach ($tonnes as $index => $net) {
            $leg = app(RecordTruckLoad::class)($this->owner, $operation, new TruckLoadData(
                vehicle: '31 AL 1'.$index.substr($reference, -1),
                reading: WeighbridgeReading::from(null, null, $net, UnitOfMeasure::MetricTonne),
                measuredAt: $completedAt->subHours(4),
            ));
            app(RecordTruckArrival::class)($this->owner, $leg, new TruckArrivalData(
                reading: WeighbridgeReading::from(null, null, $net, UnitOfMeasure::MetricTonne),
                measuredAt: $completedAt->subHours(1),
            ));
        }

        return $operation;
    }

    private function pulse(ReportingPeriod $period, bool $withMoney = true): CompanyPulse
    {
        return $this->tenant()->runForCompany($this->atlas,
            fn () => app(CompanyPulseReport::class)->for($period, $withMoney));
    }

    #[Test]
    public function the_month_counts_what_was_finished_in_it_and_nothing_else(): void
    {
        $month = $this->pulse(ReportingPeriod::Month);

        $this->assertSame(1, $month->completed, 'Only the September job.');
        $this->assertSame(1, $month->completedBefore, 'August had one too.');
        $this->assertSame('0', (string) $month->completedChange(), 'Same as the month before.');
        $this->assertSame(1, $month->active, 'The one still discharging.');
        $this->assertSame('61000.000', $month->delivered->toStorage(), '31 + 30 t reached the site.');
        $this->assertSame(2, $month->trips);

        $year = $this->pulse(ReportingPeriod::Year);
        $this->assertSame(2, $year->completed, 'Both jobs are in this year.');
        $this->assertSame('89000.000', $year->delivered->toStorage());
    }

    #[Test]
    public function the_twelve_month_series_puts_each_job_in_its_own_month(): void
    {
        $series = $this->pulse(ReportingPeriod::Month)->series;

        $this->assertCount(12, $series);
        $this->assertSame('2026-09', $series[11]['month'], 'The current month is last.');
        $this->assertSame(1, $series[11]['completed']);
        $this->assertSame(1, $series[10]['completed'], 'August.');
        $this->assertSame(0, $series[0]['completed'], 'A year ago, nothing.');
        $this->assertSame('61000.000', $series[11]['delivered']->toStorage());
    }

    #[Test]
    public function money_is_only_gathered_and_only_shown_for_someone_who_may_see_it(): void
    {
        $this->assertFalse($this->pulse(ReportingPeriod::Month, false)->showsMoney);
        $this->assertSame('0.0000', $this->pulse(ReportingPeriod::Month, false)->claimed->toStorage());

        $this->actingAs($this->owner)->get('/dashboard')->assertOk()
            ->assertSee('data-pulse="completed"', false)
            ->assertSee('data-pulse="result"', false)
            ->assertSee(__('dashboard.pulse.delivered'));

        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->actingAs($operations)->get('/dashboard')->assertOk()
            ->assertSee('data-pulse="completed"', false)
            ->assertDontSee('data-pulse="result"', false);

        // The window is the owner's to choose, and an unknown one falls back to the month.
        $this->actingAs($this->owner)->get('/dashboard?period=year')->assertOk()->assertSee('data-period="year"', false);
        $this->actingAs($this->owner)->get('/dashboard?period=nonsense')->assertOk()->assertSee('data-period="month"', false);
    }
}
