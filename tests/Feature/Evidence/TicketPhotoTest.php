<?php

declare(strict_types=1);

namespace Tests\Feature\Evidence;

use App\Domain\Evidence\Enums\PhotoFlag;
use App\Domain\Evidence\Enums\PhotoVerificationStatus;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Document;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\PhotoEvidence;
use App\Models\Port;
use App\Models\TransportLeg;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Database\Seeders\Support\ExifJpeg;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TicketPhotoTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $field;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->operation = $this->operationFor($this->atlas);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationFor(Company $company): Operation
    {
        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($company, function () use ($coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-'.uniqid(), 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    /**
     * @param  array<string, mixed>  $tags
     */
    private function photo(array $tags, string $name = 'ticket.jpg', string $label = 'TICKET'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, ExifJpeg::make($tags, $label));
    }

    /**
     * @return array<string, mixed>
     */
    private function atThePort(string $time = '2026:09:15 10:06:30'): array
    {
        return ['make' => 'Samsung', 'model' => 'SM-A546B', 'original' => $time, 'modified' => $time, 'offset' => '+03:00', 'lat' => 36.5874, 'lng' => 36.1728];
    }

    private function loadTruck(?UploadedFile $photo = null, string $vehicle = '31 AL 101', ?Operation $operation = null): TestResponse
    {
        $operation ??= $this->operation;

        return $this->actingAs($this->field)->post("/operations/{$operation->ulid}/trips", array_filter([
            'vehicle' => $vehicle, 'gross' => '46.320', 'tare' => '14.180', 'unit' => 't', 'measured_at' => '2026-09-15T10:05', 'photo' => $photo,
        ]));
    }

    private function measurement(string $vehicle = '31AL101', MeasurementPoint $point = MeasurementPoint::WeighbridgePort, ?Company $company = null): MeasurementEvent
    {
        return $this->tenant()->runForCompany($company ?? $this->atlas, fn () => TransportLeg::query()->where('vehicle_identifier', $vehicle)->sole()
            ->measurements()->where('point', $point)->whereNull('superseded_at')->sole());
    }

    private function evidence(?MeasurementEvent $measurement = null): PhotoEvidence
    {
        $measurement ??= $this->measurement();

        return $this->tenant()->runForCompany($this->atlas, fn () => PhotoEvidence::query()->where('measurement_event_id', $measurement->id)->latest('id')->firstOrFail());
    }

    private function attach(MeasurementEvent $measurement, UploadedFile $photo, ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->field)->from("/operations/{$this->operation->ulid}/trips")
            ->post("/measurements/{$measurement->ulid}/photos", ['photo' => $photo]);
    }

    #[Test]
    public function a_photo_taken_at_the_port_when_the_truck_was_weighed_is_consistent(): void
    {
        $this->loadTruck($this->photo($this->atThePort()))->assertSessionHasNoErrors();

        $evidence = $this->evidence();
        $this->assertSame(PhotoVerificationStatus::Consistent, $evidence->status);
        $this->assertSame([], $evidence->flags);
        $this->assertSame('port', $evidence->reference_source);
        $this->assertSame('2026-09-15 07:06:30', $evidence->captured_at?->format('Y-m-d H:i:s'));
        $this->assertSame(90, $evidence->time_delta_seconds);
        $this->assertLessThan(100, (int) $evidence->distance_m);

        $document = $this->tenant()->runForCompany($this->atlas, fn () => Document::query()->findOrFail($evidence->document_id));
        $this->assertSame('operation', $document->documentable_type);
        $this->assertSame('image/jpeg', $document->mime_type);
        Storage::disk('documents')->assertExists($document->storage_path);

        // The measurement itself is untouched evidence.
        $this->assertNull($this->measurement()->source_document_id);

        $owner = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->actingAs($owner)->get("/operations/{$this->operation->ulid}/trips")->assertOk()
            ->assertSee('data-photo-evidence="consistent"', false)
            ->assertSee(__('evidence.statuses.consistent'));
    }

    #[Test]
    public function far_away_edited_and_reused_photos_are_flagged_for_review(): void
    {
        $this->loadTruck()->assertSessionHasNoErrors();
        $this->loadTruck(null, '31 AL 102')->assertSessionHasNoErrors();
        $first = $this->measurement();
        $second = $this->measurement('31AL102');

        // Taken in Mersin, ~139 km away.
        $this->attach($first, $this->photo([...$this->atThePort(), 'lat' => 36.795, 'lng' => 34.64], label: 'FAR'))->assertSessionHasNoErrors();
        $far = $this->evidence($first);
        $this->assertSame(PhotoVerificationStatus::Review, $far->status);
        $this->assertSame([PhotoFlag::FarFromSite->value], $far->flags);
        $this->assertGreaterThan(130_000, (int) $far->distance_m);

        $this->attach($first, $this->photo([...$this->atThePort(), 'software' => 'Adobe Photoshop 25.0', 'modified' => '2026:09:15 11:40:00'], label: 'EDITED'))->assertSessionHasNoErrors();
        $this->assertSame([PhotoFlag::ModifiedAfterCapture->value, PhotoFlag::EditingSoftware->value], $this->evidence($first)->flags);

        // The very same file for another truck: stored once, flagged as reused.
        $bytes = ExifJpeg::make($this->atThePort(), 'SHARED');
        $this->attach($first, UploadedFile::fake()->createWithContent('a.jpg', $bytes))->assertSessionHasNoErrors();
        $this->attach($second, UploadedFile::fake()->createWithContent('b.jpg', $bytes))->assertSessionHasNoErrors();
        $reused = $this->evidence($second);
        $this->assertSame(PhotoVerificationStatus::Review, $reused->status);
        $this->assertSame([PhotoFlag::PhotoReused->value], $reused->flags);
        $this->assertSame($this->evidence($first)->document_id, $reused->document_id);

        // Attaching it twice to the same weighing is refused.
        $this->attach($second, UploadedFile::fake()->createWithContent('c.jpg', $bytes))->assertSessionHasErrors(['photo' => __('evidence.errors.already_attached')]);
    }

    #[Test]
    public function a_destination_ticket_photographed_at_the_port_needs_review(): void
    {
        $this->loadTruck()->assertSessionHasNoErrors();
        $leg = $this->tenant()->runForCompany($this->atlas, fn () => TransportLeg::query()->sole());
        $this->actingAs($this->field)->post("/trips/{$leg->ulid}/arrival", [
            'net' => '32.000', 'unit' => 't', 'measured_at' => '2026-09-15T11:40',
            'photo' => $this->photo($this->atThePort('2026:09:15 11:41:00')),
        ])->assertSessionHasNoErrors();

        $evidence = $this->evidence($this->measurement('31AL101', MeasurementPoint::WeighbridgeDestination));
        $this->assertSame(PhotoVerificationStatus::Review, $evidence->status);
        $this->assertContains(PhotoFlag::DestinationAtPort->value, $evidence->flags);
        $this->assertContains(PhotoFlag::NoReferenceLocation->value, $evidence->flags);
    }

    #[Test]
    public function a_photo_used_as_evidence_cannot_be_deleted(): void
    {
        $this->loadTruck($this->photo($this->atThePort()))->assertSessionHasNoErrors();
        $document = $this->tenant()->runForCompany($this->atlas, fn () => Document::query()->sole());
        $owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        $this->actingAs($owner)->from("/operations/{$this->operation->ulid}")->delete("/documents/{$document->ulid}")
            ->assertSessionHasErrors(['document' => __('documents.errors.in_use_as_evidence')]);
        $this->assertNull($this->tenant()->runForCompany($this->atlas, fn () => $document->fresh()?->deleted_at));
    }

    #[Test]
    public function photos_without_camera_data_are_accepted_as_partly_checked(): void
    {
        $this->loadTruck()->assertSessionHasNoErrors();
        $this->attach($this->measurement(), UploadedFile::fake()->image('screenshot.png'))->assertSessionHasNoErrors();

        $evidence = $this->evidence();
        $this->assertSame(PhotoVerificationStatus::Partial, $evidence->status);
        $this->assertSame([PhotoFlag::NoMetadata->value], $evidence->flags);
    }

    #[Test]
    public function non_images_are_rejected_but_the_trip_is_still_recorded(): void
    {
        $payload = UploadedFile::fake()->createWithContent('ticket.jpg', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

        $this->loadTruck($payload)->assertSessionHasErrors(['photo' => __('evidence.errors.not_an_image')]);

        $this->assertNotNull($this->measurement());
        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => PhotoEvidence::query()->count() + Document::query()->count()));
    }

    #[Test]
    public function attaching_photos_requires_trip_capture_and_stays_inside_the_tenant(): void
    {
        $this->loadTruck()->assertSessionHasNoErrors();
        $measurement = $this->measurement();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->attach($measurement, $this->photo($this->atThePort()), $executive)->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->attach($measurement, $this->photo($this->atThePort()), $intruder)->assertNotFound();

        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => PhotoEvidence::query()->count()));
        $this->assertSame(0, $this->tenant()->runForCompany($rival, fn () => PhotoEvidence::query()->count()));

        // The reuse check never reveals another company's photos.
        $bytes = ExifJpeg::make($this->atThePort(), 'CROSS');
        $rivalOperation = $this->operationFor($rival);
        $rivalField = $this->memberWithRole($rival, SystemRole::FieldOperator);
        $this->actingAs($rivalField)->post("/operations/{$rivalOperation->ulid}/trips", [
            'vehicle' => '06 XY 1', 'net' => '30', 'unit' => 't', 'measured_at' => '2026-09-15T10:05', 'photo' => UploadedFile::fake()->createWithContent('r.jpg', $bytes),
        ])->assertSessionHasNoErrors();
        $this->attach($measurement, UploadedFile::fake()->createWithContent('a.jpg', $bytes))->assertSessionHasNoErrors();
        $this->assertSame([], $this->evidence($measurement)->flags);
    }
}
