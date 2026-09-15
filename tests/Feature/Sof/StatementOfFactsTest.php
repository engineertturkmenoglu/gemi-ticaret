<?php

declare(strict_types=1);

namespace Tests\Feature\Sof;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Enums\SofCategory;
use App\Domain\Sof\Services\SofChronology;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Document;
use App\Models\Operation;
use App\Models\Port;
use App\Models\SofEvent;
use App\Models\SofEventRevision;
use App\Models\SofEventType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Database\Seeders\ReferenceSofEventTypesSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class StatementOfFactsTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $port;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class, ReferenceSofEventTypesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->port = $this->memberWithRole($this->atlas, SystemRole::PortOperator);
        $this->operation = $this->operationFor($this->atlas);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationFor(Company $company, OperationStatus $status = OperationStatus::Berthed): Operation
    {
        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($company, function () use ($coal, $taranto, $iskenderun, $status): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-'.uniqid(), 'status' => $status, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    private function type(string $code): SofEventType
    {
        return $this->tenant()->runAsSystem(fn () => SofEventType::query()->whereNull('company_id')->where('code', $code)->sole());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function record(string $code, string $local, array $overrides = [], ?User $actor = null, ?Operation $operation = null): TestResponse
    {
        $operation ??= $this->operation;

        return $this->actingAs($actor ?? $this->port)->post("/operations/{$operation->ulid}/sof", array_merge([
            'type' => $this->type($code)->ulid,
            'port_side' => 'discharge',
            'occurred_at' => $local,
            'confidence' => 'confirmed',
        ], $overrides));
    }

    private function events(): Collection
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => SofEvent::query()->with('type')->orderBy('occurred_at')->get());
    }

    #[Test]
    public function events_are_entered_in_port_local_time_and_stored_in_utc(): void
    {
        // Iskenderun is UTC+3; Taranto is UTC+2 in September (CEST).
        $this->record('nor_tendered', '2026-09-14T10:15')->assertSessionHasNoErrors();
        $this->record('commenced_cargo', '2026-09-01T08:00', ['port_side' => 'load'])->assertSessionHasNoErrors();

        $events = $this->events();
        $this->assertSame('2026-09-01 06:00:00', $events[0]->occurred_at->format('Y-m-d H:i:s'));
        $this->assertSame(PortSide::Load, $events[0]->port_side);
        $this->assertSame('2026-09-14 07:15:00', $events[1]->occurred_at->format('Y-m-d H:i:s'));
        $this->assertSame(DataConfidence::Confirmed, $events[1]->confidence);

        $this->actingAs($this->port)->get("/operations/{$this->operation->ulid}/sof")
            ->assertOk()
            ->assertSee('10:15')
            ->assertSee(__('sof.types.nor_tendered'))
            ->assertSee('Europe/Istanbul');
        $this->actingAs($this->port)->get("/operations/{$this->operation->ulid}/sof?side=load")->assertSee('08:00')->assertSee('Europe/Rome');
    }

    #[Test]
    public function periods_and_instants_follow_their_rules(): void
    {
        $this->record('weather_stoppage', '2026-09-14T13:00', ['ended_at' => '2026-09-14T16:30'])->assertSessionHasNoErrors();
        $this->record('awaiting_trucks', '2026-09-15T14:00')->assertSessionHasNoErrors(); // ongoing period, 11:00 UTC

        $this->record('all_fast', '2026-09-14T09:00', ['ended_at' => '2026-09-14T10:00'])->assertSessionHasErrors(['ended_at' => __('sof.errors.instant_has_end')]);
        $this->record('weather_stoppage', '2026-09-14T13:00', ['ended_at' => '2026-09-14T12:00'])->assertSessionHasErrors(['ended_at' => __('sof.errors.end_before_start')]);
        $this->record('sailed', '2026-09-16T09:00')->assertSessionHasErrors(['occurred_at' => __('sof.errors.future')]);

        $stoppage = $this->events()->first();
        $this->assertSame(210, $stoppage->durationMinutes());
        $this->actingAs($this->port)->get("/operations/{$this->operation->ulid}/sof")
            ->assertSee(__('sof.duration', ['hours' => 3, 'minutes' => 30]))
            ->assertSee(__('sof.ongoing'));
    }

    #[Test]
    public function corrections_require_a_reason_and_stay_visible(): void
    {
        $this->record('all_fast', '2026-09-14T09:00', ['remarks' => 'Port side to berth 4'])->assertSessionHasNoErrors();
        $event = $this->events()->sole();

        $payload = ['type' => $this->type('all_fast')->ulid, 'port_side' => 'discharge', 'occurred_at' => '2026-09-14T09:40', 'confidence' => 'surveyor', 'remarks' => 'Port side to berth 4'];

        $this->actingAs($this->port)->put("/sof-events/{$event->ulid}", $payload)->assertSessionHasErrors('reason');
        $this->actingAs($this->port)->put("/sof-events/{$event->ulid}", [...$payload, 'reason' => 'Per master\'s signed SOF'])->assertSessionHasNoErrors();

        $event->refresh();
        $this->assertSame('2026-09-14 06:40:00', $event->occurred_at->format('Y-m-d H:i:s'));
        $revision = $this->tenant()->runForCompany($this->atlas, fn () => SofEventRevision::query()->sole());
        $this->assertEquals(['occurred_at' => '2026-09-14 06:00:00', 'confidence' => 'confirmed'], $revision->old_values);
        $this->assertSame('Per master\'s signed SOF', $revision->reason);

        $audit = $this->auditEntries(AuditEvent::SofEventRevised)->sole();
        $this->assertSame('Per master\'s signed SOF', $audit->reason);
        $this->assertCount(0, $this->auditEntries(AuditEvent::ModelUpdated)->where('subject_type', 'sof_event'));

        $this->actingAs($this->port)->get("/operations/{$this->operation->ulid}/sof")
            ->assertSee(trans_choice('sof.corrections', 1, ['count' => 1]))
            ->assertSee('Per master&#039;s signed SOF', false);

        // Submitting identical values creates no revision.
        $this->actingAs($this->port)->put("/sof-events/{$event->ulid}", [...$payload, 'reason' => 'No actual change'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->tenant()->runForCompany($this->atlas, fn () => SofEventRevision::query()->count()));
    }

    #[Test]
    public function removal_requires_a_reason_and_is_kept_on_record(): void
    {
        $this->record('anchored', '2026-09-14T05:00')->assertSessionHasNoErrors();
        $event = $this->events()->sole();

        $this->actingAs($this->port)->delete("/sof-events/{$event->ulid}", ['reason' => 'no'])->assertSessionHasErrors('reason');
        $this->actingAs($this->port)->delete("/sof-events/{$event->ulid}", ['reason' => 'Entered on the wrong operation'])->assertRedirect();

        $this->assertSoftDeleted('sof_events', ['id' => $event->id, 'deletion_reason' => 'Entered on the wrong operation']);
        $this->assertSame('Entered on the wrong operation', $this->auditEntries(AuditEvent::SofEventRemoved)->sole()->reason);
        $this->actingAs($this->port)->get("/operations/{$this->operation->ulid}/sof")
            ->assertSee(__('sof.removed_events'))
            ->assertSee('Entered on the wrong operation');
        $this->actingAs($this->port)->put("/sof-events/{$event->ulid}", ['reason' => 'undelete'])->assertNotFound();
    }

    #[Test]
    public function chronology_problems_are_flagged_but_still_recorded(): void
    {
        $this->record('all_fast', '2026-09-14T06:00')->assertSessionHasNoErrors();
        $this->record('nor_tendered', '2026-09-14T08:00')->assertSessionHasNoErrors();
        $this->record('nor_tendered', '2026-09-14T09:00')->assertSessionHasNoErrors();
        $this->record('weather_stoppage', '2026-09-14T10:00', ['ended_at' => '2026-09-14T14:00'])->assertSessionHasNoErrors();
        $this->record('weather_stoppage', '2026-09-14T13:00', ['ended_at' => '2026-09-14T15:00'])->assertSessionHasNoErrors();
        $this->record('awaiting_trucks', '2026-09-13T09:00')->assertSessionHasNoErrors();

        $warnings = app(SofChronology::class)->warnings($this->events(), PortSide::Discharge);
        $keys = array_map(fn ($w) => $w->key, $warnings);

        $this->assertContains('milestone_order', $keys);
        $this->assertContains('milestone_repeated', $keys);
        $this->assertContains('period_overlap', $keys);
        $this->assertContains('period_open', $keys);
        $this->assertCount(6, $this->events());
        $this->assertSame([], app(SofChronology::class)->warnings($this->events(), PortSide::Load));

        $this->actingAs($this->port)->get("/operations/{$this->operation->ulid}/sof")
            ->assertSee(__('sof.warnings_title'))
            ->assertSee(__('sof.warnings.period_overlap', ['event' => __('sof.types.weather_stoppage')]));
    }

    #[Test]
    public function source_documents_must_belong_to_the_same_operation(): void
    {
        $other = $this->operationFor($this->atlas);
        $foreignDoc = $this->tenant()->runForCompany($this->atlas, function () use ($other): Document {
            $document = new Document;
            $document->forceFill([
                'documentable_type' => 'operation', 'documentable_id' => $other->id, 'document_type' => 'statement_of_facts',
                'title' => 'Other SOF', 'original_filename' => 'x.pdf', 'storage_path' => 'x', 'mime_type' => 'application/pdf',
                'size_bytes' => 1, 'sha256' => str_repeat('a', 64),
            ])->save();

            return $document;
        });

        $this->record('all_fast', '2026-09-14T06:00', ['source_document' => $foreignDoc->ulid])
            ->assertSessionHasErrors(['source_document' => __('sof.errors.document_other_record')]);

        $rival = Company::factory()->create();
        $rivalDoc = $this->tenant()->runForCompany($rival, function () use ($rival): Document {
            $op = $this->operationFor($rival);
            $document = new Document;
            $document->forceFill([
                'documentable_type' => 'operation', 'documentable_id' => $op->id, 'document_type' => 'statement_of_facts',
                'title' => 'Rival SOF', 'original_filename' => 'y.pdf', 'storage_path' => 'y', 'mime_type' => 'application/pdf',
                'size_bytes' => 1, 'sha256' => str_repeat('b', 64),
            ])->save();

            return $document;
        });
        $this->record('all_fast', '2026-09-14T06:00', ['source_document' => $rivalDoc->ulid])->assertSessionHasErrors('source_document');
        $this->assertCount(0, $this->events());
    }

    #[Test]
    public function companies_define_their_own_event_types_without_milestones(): void
    {
        $this->actingAs($this->port)->post('/settings/sof-event-types', [
            'name' => 'Customs inspection', 'category' => 'documentation', 'is_period' => '1', 'milestone' => 'berthed', 'laytime_effect' => 'excluded',
        ])->assertSessionHasNoErrors();

        $custom = $this->tenant()->runForCompany($this->atlas, fn () => SofEventType::query()->whereNotNull('company_id')->sole());
        $this->assertNull($custom->milestone);
        $this->assertSame(\App\Domain\Laytime\Enums\LaytimeEffect::Excluded, $custom->laytime_effect);
        // System defaults: rain does not count, waiting for trucks does.
        $this->assertSame([\App\Domain\Laytime\Enums\LaytimeEffect::Excluded, \App\Domain\Laytime\Enums\LaytimeEffect::Counts], [$this->type('weather_stoppage')->laytime_effect, $this->type('awaiting_trucks')->laytime_effect]);
        $this->assertSame(SofCategory::Documentation, $custom->category);

        $this->actingAs($this->port)->post("/operations/{$this->operation->ulid}/sof", [
            'type' => $custom->ulid, 'port_side' => 'discharge', 'occurred_at' => '2026-09-14T11:00', 'ended_at' => '2026-09-14T12:15', 'confidence' => 'confirmed',
        ])->assertSessionHasNoErrors();

        // System types are read-only; another company's types are invisible and unusable.
        $this->actingAs($this->port)->put("/settings/sof-event-types/{$this->type('all_fast')->ulid}", ['name' => 'Hacked', 'category' => 'other'])->assertForbidden();

        $rivalPort = $this->memberWithRole($rival = Company::factory()->create(), SystemRole::PortOperator);
        $this->actingAs($rivalPort)->get('/settings/sof-event-types')->assertOk()->assertDontSee('Customs inspection');
        $this->actingAs($rivalPort)->put("/settings/sof-event-types/{$custom->ulid}", ['name' => 'Hijack', 'category' => 'other'])->assertNotFound();
        $this->actingAs($rivalPort)->post("/operations/{$this->operationFor($rival)->ulid}/sof", [
            'type' => $custom->ulid, 'port_side' => 'discharge', 'occurred_at' => '2026-09-14T11:00', 'confidence' => 'confirmed',
        ])->assertSessionHasErrors('type');
    }

    #[Test]
    public function access_is_tenant_scoped_and_permission_gated(): void
    {
        $this->record('all_fast', '2026-09-14T06:00')->assertSessionHasNoErrors();
        $event = $this->events()->sole();

        $rival = Company::factory()->create();
        $rivalPort = $this->memberWithRole($rival, SystemRole::PortOperator);
        $this->actingAs($rivalPort)->get("/operations/{$this->operation->ulid}/sof")->assertNotFound();
        $this->actingAs($rivalPort)->put("/sof-events/{$event->ulid}", ['reason' => 'tamper with rival'])->assertNotFound();
        $this->actingAs($rivalPort)->delete("/sof-events/{$event->ulid}", ['reason' => 'tamper with rival'])->assertNotFound();

        $auditor = $this->memberWithRole($this->atlas, SystemRole::Auditor);
        $this->actingAs($auditor)->get("/operations/{$this->operation->ulid}/sof")->assertOk()->assertDontSee(__('sof.record'));
        $this->record('anchored', '2026-09-14T05:00', actor: $auditor)->assertForbidden();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get("/operations/{$this->operation->ulid}/sof")->assertForbidden();

        $cancelled = $this->operationFor($this->atlas, OperationStatus::Cancelled);
        $this->record('anchored', '2026-09-14T05:00', operation: $cancelled)->assertForbidden();
    }
}
