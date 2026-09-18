<?php

declare(strict_types=1);

namespace Tests\Feature\Integrations;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Integrations\Actions\RefreshVesselPosition;
use App\Domain\Integrations\Contracts\VesselPositionProvider;
use App\Domain\Integrations\Enums\IntegrationOutcome;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Integrations\Providers\HttpVesselPositionProvider;
use App\Domain\Integrations\Providers\NullVesselPositionProvider;
use App\Domain\Vessel\Enums\VesselType;
use App\Jobs\RefreshVesselPosition as RefreshVesselPositionJob;
use App\Models\Company;
use App\Models\IntegrationCall;
use App\Models\User;
use App\Models\Vessel;
use App\Models\VesselPositionReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A position is third-party data: it is kept with the provider's own timestamp, shown with its age, and feeds
 * nothing anyone is billed for.
 */
final class VesselPositionTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    private Vessel $vessel;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->atlas = Company::factory()->create();
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);
        $this->vessel = $this->tenant()->runForCompany($this->atlas, fn () => Vessel::query()->create([
            'name' => 'MV Aurora', 'vessel_type' => VesselType::BulkCarrier, 'imo_number' => '9123453', 'mmsi' => '271000123',
        ]));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function useProvider(array $body, int $status = 200): Http
    {
        $http = new Http;
        $http->fake(['*' => $http->response($body, $status)]);
        $this->app->instance(VesselPositionProvider::class, new HttpVesselPositionProvider(
            $http,
            'https://ais.test/v1/vessels/{imo}?mmsi={mmsi}',
            [
                'latitude' => 'position.lat', 'longitude' => 'position.lon', 'reported_at' => 'position.timestamp',
                'speed_knots' => 'position.sog', 'course_degrees' => 'position.cog',
                'destination' => 'voyage.destination', 'eta' => 'voyage.eta', 'navigational_status' => 'position.status',
            ],
            ['Authorization' => 'Bearer test-key'],
        ));

        return $http;
    }

    /**
     * @return array<string, mixed>
     */
    private function sighting(string $timestamp = '2026-09-17T11:20:00Z'): array
    {
        return [
            'position' => ['lat' => 36.5901, 'lon' => 36.1731, 'timestamp' => $timestamp, 'sog' => 11.4, 'cog' => 187.0, 'status' => 'Under way using engine'],
            'voyage' => ['destination' => 'TRISK', 'eta' => '2026-09-18T06:00:00Z'],
        ];
    }

    private function refresh(): ?VesselPositionReport
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => $this->app->make(RefreshVesselPosition::class)($this->vessel, $this->owner));
    }

    #[Test]
    public function a_sighting_is_kept_with_the_providers_own_timestamp(): void
    {
        $http = $this->useProvider($this->sighting());

        $position = $this->refresh();

        $this->assertNotNull($position);
        $this->assertSame([36.5901, 36.1731, 11.4, 187.0], [
            $position->latitude, $position->longitude, $position->speed_knots, $position->course_degrees,
        ]);
        $this->assertSame('2026-09-17 11:20', $position->reported_at->format('Y-m-d H:i'), 'The provider said when it saw her, not us.');
        $this->assertSame('2026-09-17 12:00', $position->fetched_at->format('Y-m-d H:i'));
        $this->assertSame(40, $position->ageMinutes(), 'Forty minutes old at noon.');
        $this->assertFalse($position->isStale());
        $this->assertSame(['TRISK', '2026-09-18 06:00'], [$position->destination, $position->eta?->format('Y-m-d H:i')]);

        $http->assertSent(fn (Request $request): bool => $request->url() === 'https://ais.test/v1/vessels/9123453?mmsi=271000123'
            && $request->hasHeader('Authorization', 'Bearer test-key'));

        $call = $this->tenant()->runForCompany($this->atlas, fn () => IntegrationCall::query()->sole());
        $this->assertSame([IntegrationOutcome::Succeeded, 'vessel_positions', 'MV Aurora'], [$call->outcome, $call->integration, $call->subject]);
    }

    #[Test]
    public function the_same_sighting_is_not_stored_twice_and_an_older_one_stays_as_history(): void
    {
        $this->useProvider($this->sighting());
        $first = $this->refresh();
        $this->useProvider($this->sighting());
        $again = $this->refresh();

        $this->assertSame($first?->id, $again?->id, 'Polling twice is not two sightings.');

        // A later sighting is a new row: where we thought she was stays answerable.
        $this->useProvider($this->sighting('2026-09-17T11:50:00Z'));
        $later = $this->refresh();
        $this->assertNotSame($first?->id, $later?->id);
        $this->assertSame(2, $this->tenant()->runForCompany($this->atlas, fn () => VesselPositionReport::query()->count()));
        $this->assertSame(10, $later?->ageMinutes());
    }

    #[Test]
    public function an_implausible_or_missing_position_is_no_position_at_all(): void
    {
        // Null Island is the classic "no fix" answer, and a position without a time is not a position.
        $this->useProvider(['position' => ['lat' => 0, 'lon' => 0, 'timestamp' => '2026-09-17T11:20:00Z']]);
        $this->assertNull($this->refresh());

        $this->useProvider(['position' => ['lat' => 36.59, 'lon' => 36.17]]);
        $this->assertNull($this->refresh());

        $this->useProvider([], 404);
        $this->assertNull($this->refresh());

        $this->tenant()->runForCompany($this->atlas, function (): void {
            $this->assertSame(0, VesselPositionReport::query()->count());
            $this->assertSame(3, IntegrationCall::query()->where('outcome', IntegrationOutcome::Empty)->count());
        });

        $this->useProvider([], 502);
        try {
            $this->refresh();
            $this->fail('A failing provider must reach the caller.');
        } catch (IntegrationUnavailable $failure) {
            $this->assertSame('integrations.errors.transport', $failure->reasonKey);
        }
    }

    #[Test]
    public function recording_an_imo_asks_where_she_is_without_making_anyone_wait(): void
    {
        Queue::fake();
        $this->useProvider($this->sighting());

        $this->actingAs($this->owner)->from('/vessels/create')->post('/vessels', [
            'name' => 'MV Levant Star', 'vessel_type' => 'bulk_carrier', 'imo_number' => '9111113',
        ])->assertSessionHasNoErrors();

        Queue::assertPushed(RefreshVesselPositionJob::class);

        // Editing something that is not an identifier asks nobody anything.
        Queue::fake();
        $this->actingAs($this->owner)->from("/vessels/{$this->vessel->ulid}/edit")->put("/vessels/{$this->vessel->ulid}", [
            'name' => 'MV Aurora', 'vessel_type' => 'bulk_carrier', 'imo_number' => '9123453', 'mmsi' => '271000123',
            'year_built' => '2016',
        ])->assertSessionHasNoErrors();
        Queue::assertNothingPushed();
    }

    #[Test]
    public function the_map_is_drawn_from_the_sightings_we_have(): void
    {
        $this->useProvider($this->sighting('2026-09-17T10:00:00Z'));
        $this->refresh();
        $this->useProvider($this->sighting('2026-09-17T11:20:00Z'));
        $this->refresh();

        $response = $this->actingAs($this->owner)->get("/vessels/{$this->vessel->ulid}")->assertOk();
        $response->assertSee('data-vessel-map', false);

        // Oldest first, so the track is drawn in the order she sailed it.
        // The attribute is HTML-escaped, so take the attribute first and decode only that.
        preg_match('/data-track="([^"]*)"/', (string) $response->getContent(), $matches);
        $track = json_decode(html_entity_decode($matches[1] ?? ''), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(['2026-09-17T10:00:00+00:00', '2026-09-17T11:20:00+00:00'], array_column($track, 'reported'));
        $this->assertSame([36.5901, 36.1731], [$track[0]['lat'], $track[0]['lon']]);
    }

    #[Test]
    public function the_screen_shows_the_age_and_says_the_data_is_not_ours(): void
    {
        $this->useProvider($this->sighting('2026-09-16T12:00:00Z'));
        $this->refresh();

        $this->actingAs($this->owner)->get("/vessels/{$this->vessel->ulid}")->assertOk()
            ->assertSee('data-position="ais"', false)
            ->assertSee(__('integrations.position.age', ['age' => 1440]))
            ->assertSee(__('integrations.position.stale'), false)
            ->assertSee(__('integrations.position.not_evidence'))
            ->assertSee('36.5901, 36.1731')
            ->assertDontSee('integrations.position.', false);
    }

    #[Test]
    public function with_no_provider_configured_nothing_is_fetched_and_the_screen_says_so(): void
    {
        $this->app->instance(VesselPositionProvider::class, new NullVesselPositionProvider);

        try {
            $this->refresh();
            $this->fail('An unconfigured provider must not answer.');
        } catch (IntegrationUnavailable $failure) {
            $this->assertSame('integrations.errors.not_configured', $failure->reasonKey);
        }

        $this->actingAs($this->owner)->get("/vessels/{$this->vessel->ulid}")->assertOk()
            ->assertSee('data-no-position', false)
            ->assertSee(__('integrations.position.no_provider'))
            ->assertDontSee('data-fetch-position', false);

        // Fetching reaches a third party, so it needs the integrations right rather than vessel edit rights.
        $admin = $this->memberWithRole($this->atlas, SystemRole::Administrator);
        $this->actingAs($admin)->post("/vessels/{$this->vessel->ulid}/position")->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->post("/vessels/{$this->vessel->ulid}/position")->assertNotFound();
    }
}
