<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyContact;
use App\Models\CounterpartyTypeAssignment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CounterpartyTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $commercial;

    protected function setUp(): void
    {
        parent::setUp();

        $this->atlas = Company::factory()->create(['name' => 'Atlas']);
        $this->commercial = $this->memberWithRole($this->atlas, SystemRole::CommercialManager);
    }

    /**
     * @param  list<CounterpartyType>  $types
     */
    private function counterparty(Company $company, string $name, array $types = [CounterpartyType::Supplier], array $attributes = []): Counterparty
    {
        return $this->tenant()->runForCompany($company, function () use ($name, $types, $attributes): Counterparty {
            $counterparty = Counterparty::factory()->create(['name' => $name, ...$attributes]);
            foreach ($types as $type) {
                $assignment = new CounterpartyTypeAssignment;
                $assignment->forceFill(['counterparty_id' => $counterparty->id, 'type' => $type])->save();
            }

            return $counterparty;
        });
    }

    #[Test]
    public function a_counterparty_is_created_with_several_types_and_audited(): void
    {
        $this->actingAs($this->commercial)->post('/counterparties', [
            'name' => 'Mediterranean Coal Trading',
            'legal_name' => 'Mediterranean Coal Trading S.p.A.',
            'types' => ['supplier', 'charterer'],
            'country_code' => 'IT',
            'email' => 'Ops@MedCoal.example',
            'company_id' => Company::factory()->create()->id,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $counterparty = $this->tenant()->runForCompany($this->atlas, fn () => Counterparty::query()->with('typeAssignments')->sole());
        $this->assertSame($this->atlas->id, $counterparty->company_id);
        $this->assertEqualsCanonicalizing([CounterpartyType::Supplier, CounterpartyType::Charterer], $counterparty->types());
        $this->assertSame('ops@medcoal.example', $counterparty->email);

        $this->assertCount(1, $this->auditEntries(AuditEvent::ModelCreated)->where('subject_type', 'counterparty'));
        $this->actingAs($this->commercial)->get("/counterparties/{$counterparty->ulid}")->assertOk()->assertSee('Italy')->assertSee(__('counterparties.types.charterer'));
    }

    #[Test]
    public function names_are_unique_within_a_company_only(): void
    {
        $this->counterparty(Company::factory()->create(), 'Aurora Shipping');

        $this->actingAs($this->commercial)->post('/counterparties', ['name' => 'Aurora Shipping', 'types' => ['shipowner']])->assertSessionHasNoErrors();
        $this->actingAs($this->commercial)->post('/counterparties', ['name' => 'Aurora Shipping', 'types' => ['shipowner']])->assertSessionHasErrors('name');
        $this->actingAs($this->commercial)->post('/counterparties', ['name' => 'No type', 'types' => []])->assertSessionHasErrors('types');
    }

    #[Test]
    public function permissions_decide_who_reads_and_who_writes(): void
    {
        $existing = $this->counterparty($this->atlas, 'Aurora Shipping');
        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);

        $this->actingAs($operations)->get('/counterparties')->assertOk()->assertSee('Aurora Shipping');
        $this->actingAs($operations)->get('/counterparties/create')->assertForbidden();
        $this->actingAs($operations)->put("/counterparties/{$existing->ulid}", ['name' => 'Renamed', 'types' => ['buyer']])->assertForbidden();

        $this->actingAs($executive)->get('/counterparties')->assertForbidden();
        $this->actingAs($executive)->getJson('/counterparties/search?q=Aurora')->assertForbidden();
        $this->actingAs($executive)->get('/dashboard')->assertDontSee(__('ui.nav.counterparties'));
    }

    #[Test]
    public function another_companys_counterparty_is_not_found_on_any_route(): void
    {
        $rival = Company::factory()->create();
        $foreign = $this->counterparty($rival, 'Rival Secret Supplier');
        $foreignContact = $this->tenant()->runForCompany($rival, function () use ($foreign): CounterpartyContact {
            $contact = new CounterpartyContact(['name' => 'Secret Person']);
            $contact->counterparty_id = $foreign->id;
            $contact->save();

            return $contact;
        });
        $own = $this->counterparty($this->atlas, 'Own Supplier');

        $this->actingAs($this->commercial)->get("/counterparties/{$foreign->ulid}")->assertNotFound();
        $this->actingAs($this->commercial)->get("/counterparties/{$foreign->ulid}/edit")->assertNotFound();
        $this->actingAs($this->commercial)->put("/counterparties/{$foreign->ulid}", ['name' => 'Hijacked', 'types' => ['buyer']])->assertNotFound();
        $this->actingAs($this->commercial)->post("/counterparties/{$foreign->ulid}/archive")->assertNotFound();
        $this->actingAs($this->commercial)->post("/counterparties/{$foreign->ulid}/contacts", ['name' => 'Injected'])->assertNotFound();
        // A foreign contact addressed through our own counterparty.
        $this->actingAs($this->commercial)->post("/counterparties/{$own->ulid}/contacts/{$foreignContact->ulid}/anonymize")->assertNotFound();
        $this->actingAs($this->commercial)->get('/counterparties')->assertDontSee('Rival Secret Supplier');

        $this->assertSame('Rival Secret Supplier', $this->tenant()->runAsSystem(fn () => $foreign->fresh()?->name));
        $this->assertSame('Secret Person', $this->tenant()->runAsSystem(fn () => $foreignContact->fresh()?->name));
    }

    #[Test]
    public function autocomplete_returns_only_active_matches_of_the_current_company(): void
    {
        $this->counterparty($this->atlas, 'Anadolu Lojistik', [CounterpartyType::Carrier]);
        $this->counterparty($this->atlas, 'Anadolu Coal', [CounterpartyType::Supplier]);
        $this->counterparty($this->atlas, 'Anadolu Archived', [CounterpartyType::Carrier], ['archived_at' => now()]);
        $this->counterparty(Company::factory()->create(), 'Anadolu Rival Carrier', [CounterpartyType::Carrier]);

        $this->actingAs($this->commercial)->getJson('/counterparties/search?q=anadolu')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['name' => 'Anadolu Rival Carrier'])
            ->assertJsonMissing(['name' => 'Anadolu Archived']);

        $this->actingAs($this->commercial)->getJson('/counterparties/search?q=anadolu&type=carrier')
            ->assertOk()
            ->assertExactJson(['data' => [['id' => $this->tenant()->runForCompany($this->atlas, fn () => Counterparty::query()->where('name', 'Anadolu Lojistik')->value('ulid')), 'name' => 'Anadolu Lojistik', 'types' => ['carrier']]]]);

        $this->actingAs($this->commercial)->getJson('/counterparties/search?q=a')->assertUnprocessable();
    }

    #[Test]
    public function the_csv_export_contains_only_own_rows_and_defuses_formulas(): void
    {
        $this->counterparty($this->atlas, 'Aurora Shipping', [CounterpartyType::Shipowner]);
        $this->counterparty($this->atlas, '=HYPERLINK("http://evil.example","click")');
        $this->counterparty(Company::factory()->create(), 'Rival Secret Supplier');

        $response = $this->actingAs($this->commercial)->get('/counterparties/export')->assertOk();
        $csv = $response->streamedContent();

        $this->assertStringContainsString('Aurora Shipping', $csv);
        $this->assertStringNotContainsString('Rival Secret Supplier', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get('/counterparties/export')->assertForbidden();
    }

    #[Test]
    public function contacts_are_managed_and_personal_data_never_enters_the_audit_trail(): void
    {
        $counterparty = $this->counterparty($this->atlas, 'Levant Survey Services', [CounterpartyType::Surveyor]);

        $this->actingAs($this->commercial)->post("/counterparties/{$counterparty->ulid}/contacts", [
            'name' => 'Aylin Surveyor', 'email' => 'aylin@levant.example', 'phone' => '+905551112233', 'is_primary' => '1',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->commercial)->post("/counterparties/{$counterparty->ulid}/contacts", [
            'name' => 'Kemal Backup', 'email' => 'kemal@levant.example', 'is_primary' => '1',
        ])->assertSessionHasNoErrors();

        $contacts = $this->tenant()->runForCompany($this->atlas, fn () => CounterpartyContact::query()->orderBy('id')->get());
        $this->assertFalse($contacts[0]->is_primary);
        $this->assertTrue($contacts[1]->is_primary);

        $this->actingAs($this->commercial)->post("/counterparties/{$counterparty->ulid}/contacts/{$contacts[0]->ulid}/anonymize")->assertRedirect();

        $erased = $contacts[0]->fresh();
        $this->assertNotNull($erased);
        $this->assertTrue($erased->isAnonymized());
        $this->assertNull($erased->email);
        $this->assertNull($erased->phone);
        $this->actingAs($this->commercial)->get("/counterparties/{$counterparty->ulid}")
            ->assertDontSee('aylin@levant.example')
            ->assertSee(__('counterparties.contacts.anonymized_name'));

        $trail = $this->tenant()->runAsSystem(fn () => AuditLog::query()->get()->toJson());
        foreach (['Aylin Surveyor', 'aylin@levant.example', '+905551112233', 'Kemal Backup'] as $personal) {
            $this->assertStringNotContainsString($personal, $trail);
        }

        // An erased contact cannot be edited back into existence.
        $this->actingAs($this->commercial)->put("/counterparties/{$counterparty->ulid}/contacts/{$contacts[0]->ulid}", ['name' => 'Aylin Again'])->assertNotFound();
    }

    #[Test]
    public function archived_counterparties_leave_default_lists_and_can_be_restored(): void
    {
        $counterparty = $this->counterparty($this->atlas, 'Hatay Nakliyat', [CounterpartyType::Carrier]);

        $this->actingAs($this->commercial)->post("/counterparties/{$counterparty->ulid}/archive")->assertRedirect();
        $this->actingAs($this->commercial)->get('/counterparties')->assertDontSee('Hatay Nakliyat');
        $this->actingAs($this->commercial)->get('/counterparties?archived=1')->assertSee('Hatay Nakliyat');

        $this->actingAs($this->commercial)->post("/counterparties/{$counterparty->ulid}/restore")->assertRedirect();
        $this->actingAs($this->commercial)->get('/counterparties')->assertSee('Hatay Nakliyat');
    }
}
