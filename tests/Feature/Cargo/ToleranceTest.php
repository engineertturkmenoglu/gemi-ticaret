<?php

declare(strict_types=1);

namespace Tests\Feature\Cargo;

use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;
use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Cargo\Services\ToleranceCalculator;
use App\Domain\Cargo\Services\ToleranceProfileResolver;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Port;
use App\Models\ToleranceProfile;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ToleranceTest extends TestCase
{
    use RefreshDatabase;

    private function profile(array $attributes): ToleranceProfile
    {
        $profile = new ToleranceProfile;
        $profile->forceFill(['scope' => ToleranceScope::Operation, 'expected_loss_pct' => '0', 'minimum_tolerance_base' => null, ...$attributes]);

        return $profile;
    }

    private function kg(string $value): Quantity
    {
        return Quantity::of($value, UnitOfMeasure::Kilogram);
    }

    #[Test]
    public function operation_tolerance_allows_expected_loss_plus_band_for_shortages(): void
    {
        // 18,500 t BL: expected loss 0.25 % = 46,250 kg, band 0.5 % = 92,500 kg (bc).
        $profile = $this->profile(['expected_loss_pct' => '0.2500', 'tolerance_pct' => '0.5000']);
        $calculator = new ToleranceCalculator;
        $reference = $this->kg('18500000');

        $at = $calculator->evaluate($profile, $reference, $this->kg('-138750'));
        $this->assertTrue($at->withinTolerance);
        $this->assertSame('138750.000', $at->allowedShortage->toStorage());
        $this->assertSame('92500.000', $at->allowedExcess->toStorage());
        $this->assertSame('46250.000', $at->expectedLoss->toStorage());

        $this->assertFalse($calculator->evaluate($profile, $reference, $this->kg('-138750.001'))->withinTolerance);
        $this->assertTrue($calculator->evaluate($profile, $reference, $this->kg('92500'))->withinTolerance);
        $this->assertFalse($calculator->evaluate($profile, $reference, $this->kg('92500.001'))->withinTolerance);
    }

    #[Test]
    public function a_minimum_tolerance_applies_when_it_is_greater_than_the_percentage(): void
    {
        // Truck 32,140 kg: 0.5 % = 160.7 kg < 200 kg minimum (weighbridge accuracy).
        $profile = $this->profile(['scope' => ToleranceScope::Leg, 'tolerance_pct' => '0.5000', 'minimum_tolerance_base' => '200.000']);
        $calculator = new ToleranceCalculator;

        $this->assertTrue($calculator->evaluate($profile, $this->kg('32140'), $this->kg('-200'))->withinTolerance);
        $this->assertFalse($calculator->evaluate($profile, $this->kg('32140'), $this->kg('-200.5'))->withinTolerance);
        // For a large reference the percentage wins: 0.5 % of 60,000 kg = 300 kg.
        $this->assertTrue($calculator->evaluate($profile, $this->kg('60000'), $this->kg('-300'))->withinTolerance);
    }

    #[Test]
    public function the_most_specific_profile_of_the_current_company_wins(): void
    {
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $atlas = Company::factory()->create();
        $rival = Company::factory()->create();

        [$coal, $wheat, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Commodity::query()->where('name', 'Wheat')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        $make = fn (Company $company, array $attributes) => $this->tenant()->runForCompany($company, function () use ($attributes): ToleranceProfile {
            $profile = new ToleranceProfile;
            $profile->forceFill(['scope' => ToleranceScope::Operation, 'expected_loss_pct' => '0', 'tolerance_pct' => '1', ...$attributes])->save();

            return $profile;
        });

        $companyDefault = $make($atlas, ['notes' => 'company default']);
        $coalAnyRoute = $make($atlas, ['commodity_id' => $coal->id, 'notes' => 'coal']);
        $coalToIskenderun = $make($atlas, ['commodity_id' => $coal->id, 'discharge_port_id' => $iskenderun->id, 'notes' => 'coal to iskenderun']);
        $coalTarantoIskenderun = $make($atlas, ['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id, 'notes' => 'coal taranto-iskenderun']);
        $routeOnly = $make($atlas, ['load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id, 'notes' => 'route only']);
        $make($rival, ['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id, 'tolerance_pct' => '9', 'notes' => 'rival']);
        $legProfile = $make($atlas, ['commodity_id' => $coal->id, 'scope' => ToleranceScope::Leg, 'notes' => 'coal legs']);

        $resolve = fn (ToleranceScope $scope, ?Commodity $commodity, ?Port $load = null, ?Port $discharge = null) => $this->tenant()->runForCompany($atlas, fn () => app(ToleranceProfileResolver::class)->resolve($scope, $commodity, $load, $discharge));

        $this->assertSame($coalTarantoIskenderun->id, $resolve(ToleranceScope::Operation, $coal, $taranto, $iskenderun)?->id);
        $this->assertSame($coalToIskenderun->id, $resolve(ToleranceScope::Operation, $coal, null, $iskenderun)?->id);
        $this->assertSame($coalAnyRoute->id, $resolve(ToleranceScope::Operation, $coal)?->id);
        // A commodity-specific rule beats a route-only rule.
        $this->assertSame($coalAnyRoute->id, $resolve(ToleranceScope::Operation, $coal, $taranto, null)?->id);
        $this->assertSame($routeOnly->id, $resolve(ToleranceScope::Operation, $wheat, $taranto, $iskenderun)?->id);
        $this->assertSame($companyDefault->id, $resolve(ToleranceScope::Operation, $wheat)?->id);
        $this->assertSame($legProfile->id, $resolve(ToleranceScope::Leg, $coal, $taranto, $iskenderun)?->id);

        // The rival's profile never leaks into our resolution.
        $this->assertNotSame('rival', $resolve(ToleranceScope::Operation, $coal, $taranto, $iskenderun)?->notes);
        $this->assertNull($this->tenant()->runForCompany(Company::factory()->create(), fn () => app(ToleranceProfileResolver::class)->resolve(ToleranceScope::Operation, $coal)));

        $this->assertSame(CargoType::BulkDry, $coal->cargo_type);
        $this->assertSame(PrimaryMeasure::Weight, $coal->primary_measure);
    }
}
