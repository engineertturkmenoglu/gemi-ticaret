<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Intelligence\Contracts\AiProvider;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Enums\ProposalFieldStatus;
use App\Domain\Intelligence\Enums\ProposalStatus;
use App\Domain\Intelligence\Providers\FakeAiProvider;
use App\Domain\Intelligence\Services\ExtractSofEvents;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Enums\PortSide;
use App\Models\AiProposal;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Document;
use App\Models\Operation;
use App\Models\Port;
use App\Models\SofEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Database\Seeders\ReferenceSofEventTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A statement of facts is read into proposed entries in the port's own local time; a person confirms each one
 * and only then does it reach the timeline — converted to UTC by the system, not by the model.
 */
final class SofExtractionTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $operations;

    private Operation $operation;

    private Document $document;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 10:00:00', 'UTC'));
        Storage::fake('documents');
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class, ReferenceSofEventTypesSeeder::class]);
        $this->atlas = Company::factory()->create(['default_timezone' => 'Europe/Istanbul']);
        $this->operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        $this->operation = $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-SOF-AI', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            return $operation;
        });

        $this->actingAs($this->operations)->from("/operations/{$this->operation->ulid}")->post('/documents', [
            'documentable_type' => 'operation',
            'documentable' => $this->operation->ulid,
            'document_type' => 'statement_of_facts',
            'file' => UploadedFile::fake()->createWithContent('sof-aurora.txt',
                "STATEMENT OF FACTS — DISCHARGE PORT ISKENDERUN\n14/09/2026 08:00 NOR tendered\n14/09/2026 14:00 Vessel berthed\n15/09/2026 06:00-12:00 Rain stopped work\n"),
        ])->assertSessionHasNoErrors();

        $this->document = $this->tenant()->runForCompany($this->atlas, fn () => Document::query()->latest('id')->sole());
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function enable(FakeAiProvider $provider): void
    {
        config(['cargoflow.ai.enabled' => true, 'cargoflow.ai.monthly_budget_usd' => '50']);
        $this->app->instance(AiProvider::class, $provider);
    }

    private function answer(): string
    {
        // Three usable entries, and four the review screen must never see: an unknown type, a period with no
        // end, a moment with an end, and an entry with no quote.
        return json_encode(['events' => [
            ['type' => 'nor_tendered', 'port_side' => 'discharge', 'start' => '2026-09-14 08:00', 'end' => null, 'quote' => '14/09/2026 08:00 NOR tendered'],
            ['type' => 'all_fast', 'port_side' => 'discharge', 'start' => '2026-09-14 14:00', 'end' => null, 'quote' => '14/09/2026 14:00 Vessel berthed'],
            ['type' => 'weather_stoppage', 'port_side' => 'discharge', 'start' => '2026-09-15 06:00', 'end' => '2026-09-15 12:00', 'quote' => '15/09/2026 06:00-12:00 Rain stopped work'],
            ['type' => 'master_had_breakfast', 'port_side' => 'discharge', 'start' => '2026-09-15 07:00', 'end' => null, 'quote' => 'Breakfast served'],
            ['type' => 'weather_stoppage', 'port_side' => 'discharge', 'start' => '2026-09-16 06:00', 'end' => null, 'quote' => 'Rain again'],
            ['type' => 'all_fast', 'port_side' => 'discharge', 'start' => '2026-09-16 08:00', 'end' => '2026-09-16 09:00', 'quote' => 'Berthed again'],
            ['type' => 'nor_tendered', 'port_side' => 'load', 'start' => '2026-09-01 08:00', 'end' => null, 'quote' => ''],
        ]], JSON_THROW_ON_ERROR);
    }

    private function extract(): TestResponse
    {
        return $this->actingAs($this->operations)->from("/operations/{$this->operation->ulid}/sof")
            ->post("/operations/{$this->operation->ulid}/sof-proposals", ['document' => $this->document->ulid]);
    }

    private function proposal(): AiProposal
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => AiProposal::query()->with('fields')->latest('id')->firstOrFail());
    }

    #[Test]
    public function only_usable_entries_become_a_proposal_and_the_timeline_is_untouched(): void
    {
        $provider = (new FakeAiProvider('fake-sonnet'))->answerWith($this->answer());
        $this->enable($provider);

        $this->extract()->assertRedirect();
        $proposal = $this->proposal();

        $this->assertSame([AiPurpose::ExtractSof, ProposalStatus::Pending, ExtractSofEvents::PROMPT_VERSION], [
            $proposal->purpose, $proposal->status, $proposal->prompt_version,
        ]);
        $this->assertSame([
            'nor_tendered|discharge|2026-09-14 08:00|',
            'all_fast|discharge|2026-09-14 14:00|',
            'weather_stoppage|discharge|2026-09-15 06:00|2026-09-15 12:00',
        ], $proposal->fields->pluck('proposed_value')->all(), 'Unknown types, half periods, ended moments and unquoted lines are dropped.');

        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(0, SofEvent::query()->count(), 'Nothing reaches the timeline yet.'));

        $this->assertStringContainsString('nor_tendered', $provider->prompts[0]->system);
        $this->assertStringContainsString('weather_stoppage', $provider->prompts[0]->system);
        $this->assertStringContainsString('Never convert to UTC', $provider->prompts[0]->system);
        $this->assertSame('sof-aurora.txt', $provider->prompts[0]->attachment?->name);

        $this->actingAs($this->operations)->get("/sof-proposals/{$proposal->ulid}")->assertOk()
            ->assertSee('data-proposal-field="event.1"', false)
            ->assertSee('14/09/2026 08:00 NOR tendered')
            ->assertSee('2026-09-15 06:00')
            ->assertSee(__('ai.proposal.port_local'));
    }

    #[Test]
    public function confirmed_entries_are_written_in_utc_from_the_ports_own_local_time(): void
    {
        $this->enable((new FakeAiProvider)->answerWith($this->answer()));
        $this->extract();
        $proposal = $this->proposal();
        $field = fn (int $n) => $proposal->fields->firstWhere('path', 'event.'.$n);

        $this->actingAs($this->operations)->from("/sof-proposals/{$proposal->ulid}")
            ->post("/sof-proposals/{$proposal->ulid}/apply")->assertSessionHasErrors(['ai' => __('ai.errors.fields_pending')]);

        $decide = fn (int $n, array $payload) => $this->actingAs($this->operations)->from("/sof-proposals/{$proposal->ulid}")
            ->post('/ai-proposal-fields/'.$field($n)->ulid, $payload)->assertSessionHasNoErrors();
        $decide(1, ['decision' => 'accept']);
        // Corrected while confirming: the paper says 14:00, the agent's log says 14:30.
        $decide(2, ['decision' => 'accept', 'value' => 'all_fast|discharge|2026-09-14 14:30|']);
        $decide(3, ['decision' => 'reject']);

        // A correction that breaks the rules is refused even from a person.
        $this->actingAs($this->operations)->from("/sof-proposals/{$proposal->ulid}")
            ->post('/ai-proposal-fields/'.$field(1)->ulid, ['decision' => 'accept', 'value' => 'nor_tendered|discharge|2026-09-14 08:00|2026-09-14 09:00'])
            ->assertSessionHasErrors();

        $this->actingAs($this->operations)->from("/sof-proposals/{$proposal->ulid}")
            ->post("/sof-proposals/{$proposal->ulid}/apply")
            ->assertRedirect("/operations/{$this->operation->ulid}/sof")
            ->assertSessionHas('status', __('ai.proposal.sof_applied', ['written' => 2, 'skipped' => 0]));

        // Iskenderun is UTC+3: 08:00 local is 05:00 UTC, and the corrected 14:30 local is 11:30 UTC.
        $events = $this->tenant()->runForCompany($this->atlas, fn () => SofEvent::query()->with('type')->orderBy('occurred_at')->get());
        $this->assertSame(['2026-09-14 05:00', '2026-09-14 11:30'], $events->map(fn (SofEvent $e) => $e->occurred_at->format('Y-m-d H:i'))->all());
        $this->assertSame(['nor_tendered', 'all_fast'], $events->map(fn (SofEvent $e) => $e->type->code)->all());
        $this->assertSame([DataConfidence::AiExtracted, DataConfidence::AiExtracted], $events->pluck('confidence')->all());
        $this->assertSame([$this->document->id, $this->document->id], $events->pluck('source_document_id')->all());
        $this->assertSame([PortSide::Discharge, PortSide::Discharge], $events->pluck('port_side')->all());
        $this->assertNull($events->first()?->ended_at);

        $this->assertSame(ProposalStatus::Applied, $this->proposal()->status);
        $this->assertSame(ProposalFieldStatus::Rejected, $this->proposal()->fields->firstWhere('path', 'event.3')?->status);
    }

    #[Test]
    public function applying_the_same_document_twice_does_not_duplicate_the_timeline(): void
    {
        $this->enable((new FakeAiProvider)->answerWith($this->answer())->answerWith($this->answer()));
        $this->extract();
        $first = $this->proposal();
        foreach ($first->fields as $field) {
            $this->actingAs($this->operations)->post('/ai-proposal-fields/'.$field->ulid, ['decision' => 'accept'])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->operations)->post("/sof-proposals/{$first->ulid}/apply")
            ->assertSessionHas('status', __('ai.proposal.sof_applied', ['written' => 3, 'skipped' => 0]));

        $this->extract();
        $second = $this->proposal();
        $this->assertNotSame($first->id, $second->id);
        foreach ($second->fields as $field) {
            $this->actingAs($this->operations)->post('/ai-proposal-fields/'.$field->ulid, ['decision' => 'accept'])->assertSessionHasNoErrors();
        }
        $this->actingAs($this->operations)->post("/sof-proposals/{$second->ulid}/apply")
            ->assertSessionHas('status', __('ai.proposal.sof_applied', ['written' => 0, 'skipped' => 3]));

        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(3, SofEvent::query()->count()));
    }

    #[Test]
    public function an_answer_with_no_usable_entry_makes_no_proposal(): void
    {
        $this->enable((new FakeAiProvider)->answerWith('The vessel seems to have arrived sometime on the 14th.'));
        $this->extract()->assertRedirect("/operations/{$this->operation->ulid}/sof")
            ->assertSessionHasErrors(['ai' => __('ai.proposal.no_events')]);
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(0, AiProposal::query()->count()));
    }

    #[Test]
    public function reading_a_sof_and_confirming_it_are_separate_rights_and_stay_inside_the_tenant(): void
    {
        $this->enable((new FakeAiProvider)->answerWith($this->answer()));
        $this->extract();
        $proposal = $this->proposal();

        // Keeping the timeline is not the same as letting a model read it: a port operator may record events
        // by hand but has no AI right, so proposing and reviewing are both closed to them.
        $port = $this->memberWithRole($this->atlas, SystemRole::PortOperator);
        $this->actingAs($port)->post("/operations/{$this->operation->ulid}/sof-proposals", ['document' => $this->document->ulid])->assertForbidden();
        $this->actingAs($port)->get("/sof-proposals/{$proposal->ulid}")->assertForbidden();

        // Confirming an entry writes to the timeline: an AI reader without sof.manage cannot.
        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);
        $this->actingAs($finance)->post("/sof-proposals/{$proposal->ulid}/apply")->assertForbidden();

        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->post("/operations/{$this->operation->ulid}/sof-proposals", ['document' => $this->document->ulid])->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get("/sof-proposals/{$proposal->ulid}")->assertNotFound();
        $this->actingAs($intruder)->post("/sof-proposals/{$proposal->ulid}/apply")->assertNotFound();
    }
}
