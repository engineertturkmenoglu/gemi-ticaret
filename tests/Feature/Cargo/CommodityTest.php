<?php

declare(strict_types=1);

namespace Tests\Feature\Cargo;

use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Contracts\ReconciliationStrategyInterface;
use App\Domain\Reconciliation\Contracts\ReconciliationSubject;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotAvailable;
use App\Domain\Reconciliation\Services\ReconciliationEngine;
use App\Domain\Reconciliation\ValueObjects\ReconciliationLine;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Port;
use App\Models\ToleranceProfile;
use App\Models\User;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CommodityTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $operations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
    }

    private function template(string $name): Commodity
    {
        return $this->tenant()->runAsSystem(fn () => Commodity::query()->whereNull('company_id')->where('name', $name)->sole());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Petcoke',
            'cargo_type' => 'bulk_dry',
            'primary_measure' => 'weight',
            'default_unit' => 't',
            'quality_tracked' => '1',
            'moisture_governed' => '1',
        ], $overrides);
    }

    #[Test]
    public function templates_cover_every_cargo_family_and_seeding_is_idempotent(): void
    {
        $this->seed(ReferenceCommoditiesSeeder::class);

        $types = $this->tenant()->runAsSystem(fn () => Commodity::query()->whereNull('company_id')->get());
        $this->assertCount(8, $types);
        $this->assertEqualsCanonicalizing(
            ['bulk_weight', 'liquid_volume', 'unit_count', 'container', 'piece'],
            $types->map(fn (Commodity $c) => $c->reconciliationStrategy()->value)->unique()->values()->all(),
        );
        $this->assertTrue($this->template('Urea, bagged 50 kg')->secondary_measures->contains(PrimaryMeasure::Weight));
    }

    #[Test]
    public function a_company_defines_its_own_commodity(): void
    {
        $this->actingAs($this->operations)->post('/commodities', $this->payload(['secondary_measures' => ['volume']]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $petcoke = $this->tenant()->runForCompany($this->atlas, fn () => Commodity::query()->whereNotNull('company_id')->sole());
        $this->assertSame($this->atlas->id, $petcoke->company_id);
        $this->assertTrue($petcoke->moisture_governed);
        $this->assertSame([PrimaryMeasure::Volume], $petcoke->secondary_measures->all());

        $this->actingAs($this->operations)->get("/commodities/{$petcoke->ulid}")
            ->assertOk()
            ->assertSee(__('cargo.strategies.bulk_weight'));
    }

    #[Test]
    public function commodity_invariants_are_enforced(): void
    {
        $cases = [
            'primary_measure' => ['cargo_type' => 'bulk_dry', 'primary_measure' => 'piece', 'default_unit' => 'pcs'],
            'default_unit' => ['cargo_type' => 'bulk_dry', 'primary_measure' => 'weight', 'default_unit' => 'm3'],
            'secondary_measures' => ['secondary_measures' => ['weight']],
            'moisture_governed' => ['cargo_type' => 'bulk_liquid', 'primary_measure' => 'volume', 'default_unit' => 'm3', 'moisture_governed' => '1'],
        ];

        foreach ($cases as $field => $overrides) {
            $this->actingAs($this->operations)->post('/commodities', $this->payload(['name' => 'Case '.$field, ...$overrides]))
                ->assertSessionHasErrors($field);
        }

        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => Commodity::query()->whereNotNull('company_id')->count()));
    }

    #[Test]
    public function templates_are_read_only_and_foreign_commodities_invisible(): void
    {
        $coal = $this->template('Steam coal');
        $rivalCommodity = $this->tenant()->runForCompany(Company::factory()->create(), function (): Commodity {
            $commodity = new Commodity(['name' => 'Rival Secret Blend', 'cargo_type' => CargoType::BulkDry, 'primary_measure' => PrimaryMeasure::Weight, 'secondary_measures' => [], 'default_unit' => UnitOfMeasure::MetricTonne]);
            $commodity->save();

            return $commodity;
        });

        $this->actingAs($this->operations)->get("/commodities/{$coal->ulid}")->assertOk()->assertSee(__('cargo.template_notice'));
        $this->actingAs($this->operations)->get("/commodities/{$coal->ulid}/edit")->assertForbidden();
        $this->actingAs($this->operations)->put("/commodities/{$coal->ulid}", $this->payload(['name' => 'Steam coal']))->assertForbidden();

        $this->actingAs($this->operations)->get('/commodities')->assertDontSee('Rival Secret Blend');
        $this->actingAs($this->operations)->get("/commodities/{$rivalCommodity->ulid}")->assertNotFound();
        $this->actingAs($this->operations)->post("/commodities/{$rivalCommodity->ulid}/tolerance-profiles", ['scope' => 'operation', 'expected_loss_pct' => '0', 'tolerance_pct' => '1'])->assertNotFound();
    }

    #[Test]
    public function tolerance_profiles_are_company_owned_even_for_templates(): void
    {
        $coal = $this->template('Steam coal');
        $iskenderun = $this->tenant()->runAsSystem(fn () => Port::query()->where('unlocode', 'TRISK')->sole());

        $this->actingAs($this->operations)->post("/commodities/{$coal->ulid}/tolerance-profiles", [
            'scope' => 'operation', 'discharge_port' => $iskenderun->ulid,
            'expected_loss_pct' => '0.25', 'tolerance_pct' => '0.5', 'minimum_tolerance' => '20', 'minimum_tolerance_unit' => 't',
        ])->assertSessionHasNoErrors();

        $profile = $this->tenant()->runForCompany($this->atlas, fn () => ToleranceProfile::query()->sole());
        $this->assertSame($this->atlas->id, $profile->company_id);
        $this->assertSame('20000.000', $profile->minimum_tolerance_base);
        $this->assertSame('0.2500', $profile->expected_loss_pct);

        // Same commodity/route/scope twice is rejected; other companies never see the profile.
        $this->actingAs($this->operations)->post("/commodities/{$coal->ulid}/tolerance-profiles", [
            'scope' => 'operation', 'discharge_port' => $iskenderun->ulid, 'expected_loss_pct' => '0', 'tolerance_pct' => '1',
        ])->assertSessionHasErrors('scope');

        $rivalOps = $this->memberWithRole(Company::factory()->create(), SystemRole::OperationsManager);
        $this->actingAs($rivalOps)->get("/commodities/{$coal->ulid}")->assertOk()->assertSee(__('cargo.tolerance.empty'));
        $this->actingAs($rivalOps)->delete("/tolerance-profiles/{$profile->ulid}")->assertNotFound();

        $this->actingAs($this->operations)->delete("/tolerance-profiles/{$profile->ulid}")->assertRedirect();
        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => ToleranceProfile::query()->count()));
    }

    #[Test]
    public function tolerance_input_is_validated_including_ports_of_other_companies(): void
    {
        $coal = $this->template('Steam coal');
        $rivalPort = $this->tenant()->runForCompany(Company::factory()->create(), function (): Port {
            $port = new Port(['name' => 'Rival Jetty', 'country_code' => 'TR', 'timezone' => 'Europe/Istanbul']);
            $port->save();

            return $port;
        });

        $this->actingAs($this->operations)->post("/commodities/{$coal->ulid}/tolerance-profiles", [
            'scope' => 'sideways', 'load_port' => $rivalPort->ulid, 'expected_loss_pct' => '-1', 'tolerance_pct' => '101',
            'minimum_tolerance' => '5', 'minimum_tolerance_unit' => 'bogus',
        ])->assertSessionHasErrors(['scope', 'load_port', 'expected_loss_pct', 'tolerance_pct', 'minimum_tolerance_unit']);
    }

    #[Test]
    public function permissions_gate_commodities(): void
    {
        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);
        $port = $this->memberWithRole($this->atlas, SystemRole::PortOperator);

        $this->actingAs($finance)->get('/commodities')->assertForbidden();
        $this->actingAs($port)->get('/commodities')->assertOk();
        $this->actingAs($port)->post('/commodities', $this->payload())->assertForbidden();
        $this->actingAs($port)->post("/commodities/{$this->template('Wheat')->ulid}/tolerance-profiles", ['scope' => 'operation', 'expected_loss_pct' => '0', 'tolerance_pct' => '1'])->assertForbidden();
    }

    #[Test]
    public function the_engine_runs_registered_strategies_and_refuses_missing_ones(): void
    {
        $subject = new class implements ReconciliationSubject
        {
            public function __construct(public CargoType $type = CargoType::BulkDry, public PrimaryMeasure $measure = PrimaryMeasure::Weight) {}

            public function reconciliationCargoType(): CargoType
            {
                return $this->type;
            }

            public function reconciliationPrimaryMeasure(): PrimaryMeasure
            {
                return $this->measure;
            }
        };

        $fake = new class implements ReconciliationStrategyInterface
        {
            public function key(): ReconciliationStrategyKey
            {
                return ReconciliationStrategyKey::BulkWeight;
            }

            public function version(): string
            {
                return 'fake@1';
            }

            public function reconcile(ReconciliationSubject $subject): ReconciliationResult
            {
                $t = Quantity::of('1', UnitOfMeasure::MetricTonne);

                return new ReconciliationResult($this->key(), $this->version(), $t, Quantity::of('0', UnitOfMeasure::MetricTonne), true, null, [
                    new ReconciliationLine('fake', $t, DataConfidence::Calculated),
                ]);
            }
        };

        $engine = new ReconciliationEngine([$fake]);
        $this->assertTrue($engine->supports($subject));
        $this->assertSame('fake@1', $engine->reconcile($subject)->engineVersion);

        $liquid = new $subject(CargoType::BulkLiquid, PrimaryMeasure::Volume);
        $this->assertFalse($engine->supports($liquid));
        $this->expectException(ReconciliationNotAvailable::class);
        app(ReconciliationEngine::class)->reconcile($liquid);
    }
}
