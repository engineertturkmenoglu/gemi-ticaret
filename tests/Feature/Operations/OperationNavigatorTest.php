<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Services\OperationNavigator;
use App\Domain\Operation\ValueObjects\OperationSection;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An operation is the place everything about it is reachable from — but only what the person in front
 * of it is allowed to open, and with the count that tells them whether it is worth opening.
 */
final class OperationNavigatorTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();

        $this->tenant()->runForCompany($this->atlas, function (): void {
            $operation = new Operation([
                'commodity_id' => Commodity::query()->withoutGlobalScopes()->where('name', 'Steam coal')->sole()->id,
                'load_port_id' => Port::query()->withoutGlobalScopes()->where('unlocode', 'ITTAR')->sole()->id,
                'discharge_port_id' => Port::query()->withoutGlobalScopes()->where('unlocode', 'TRISK')->sole()->id,
            ]);
            $operation->forceFill(['reference' => 'OP-NAV-1', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();
            $this->operation = $operation;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * @return list<string>
     */
    private function keysFor(User $user): array
    {
        return $this->tenant()->runForCompany($this->atlas, fn (): array => array_map(
            fn (OperationSection $section): string => $section->key,
            app(OperationNavigator::class)->sections($this->operation, $user),
        ));
    }

    #[Test]
    public function every_part_of_an_operation_is_offered_to_someone_who_owns_it(): void
    {
        $keys = $this->keysFor($this->memberWithRole($this->atlas, SystemRole::Owner));

        $this->assertSame([
            'overview', 'sof', 'trips', 'quantities', 'exceptions', 'reconciliation',
            'laytime', 'cases', 'costs', 'invoices', 'pnl', 'explanation',
        ], $keys, 'In the order the work happens.');
    }

    #[Test]
    public function the_bar_never_offers_a_screen_the_person_cannot_open(): void
    {
        $field = $this->keysFor($this->memberWithRole($this->atlas, SystemRole::FieldOperator));
        $this->assertNotContains('pnl', $field, 'A field operator has no business with the result.');
        $this->assertNotContains('costs', $field);

        $finance = $this->keysFor($this->memberWithRole($this->atlas, SystemRole::FinanceManager));
        $this->assertContains('pnl', $finance);

        $this->assertSame([], $this->tenant()->runForCompany($this->atlas,
            fn () => app(OperationNavigator::class)->sections($this->operation, null)), 'Nobody signed in, nothing offered.');
    }

    #[Test]
    public function the_screen_shows_where_the_operation_stands_and_what_is_ahead(): void
    {
        $owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        $this->actingAs($owner)->get("/operations/{$this->operation->ulid}")->assertOk()
            ->assertSee('data-operation-stepper="discharging"', false)
            ->assertSee('data-step="completed"', false)
            ->assertSee(__('operations.stepper.step', ['done' => 6, 'total' => 9]))
            ->assertSee(__('operations.stepper.next', ['status' => OperationStatus::Completed->label()]))
            ->assertSee('data-nav-section="trips"', false);

        // And from a screen underneath it, the rest of the operation is still one click away.
        $this->actingAs($owner)->get("/operations/{$this->operation->ulid}/trips")->assertOk()
            ->assertSee('data-operation-nav="trips"', false)
            ->assertSee('data-nav-section="laytime"', false);
    }
}
