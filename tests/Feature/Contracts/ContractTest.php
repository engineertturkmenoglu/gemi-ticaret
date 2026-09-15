<?php

declare(strict_types=1);

namespace Tests\Feature\Contracts;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Document;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ContractTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $commercial;

    private Commodity $coal;

    private Port $taranto;

    private Port $iskenderun;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->commercial = $this->memberWithRole($this->atlas, SystemRole::CommercialManager);
        [$this->coal, $this->taranto, $this->iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);
    }

    private function counterparty(Company $company, string $name, CounterpartyType ...$types): Counterparty
    {
        return $this->tenant()->runForCompany($company, function () use ($name, $types): Counterparty {
            $counterparty = Counterparty::factory()->create(['name' => $name]);
            foreach ($types as $type) {
                $assignment = new CounterpartyTypeAssignment;
                $assignment->forceFill(['counterparty_id' => $counterparty->id, 'type' => $type])->save();
            }

            return $counterparty;
        });
    }

    private function operation(Company $company, ?Commodity $commodity = null, string $reference = 'OP-T-1'): Operation
    {
        return $this->tenant()->runForCompany($company, function () use ($commodity, $reference): Operation {
            $operation = new Operation(['commodity_id' => ($commodity ?? $this->coal)->id, 'load_port_id' => $this->taranto->id, 'discharge_port_id' => $this->iskenderun->id]);
            $operation->forceFill(['reference' => $reference, 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function charterParty(Counterparty $owner, array $overrides = []): array
    {
        return array_merge([
            'contract_type' => 'voyage_charter',
            'reference' => 'CP-AUR-2026-07',
            'status' => 'active',
            'counterparty' => $owner->ulid,
            'commodity' => $this->coal->ulid,
            'contract_date' => '2026-07-14',
            'load_port' => $this->taranto->ulid,
            'discharge_port' => $this->iskenderun->ulid,
            'laycan_start' => '2026-08-30',
            'laycan_end' => '2026-09-03',
            'quantity' => '18500',
            'quantity_unit' => 't',
            'quantity_tolerance_pct' => '10',
            'discharge_rate' => '8000',
            'discharge_rate_unit' => 't',
            'laytime_basis' => 'shinc',
            'notice_time_hours' => '6',
            'laytime_allowed_hours' => '55.5',
            'demurrage_rate_per_day' => '18000',
            'despatch_rate_per_day' => '9000',
            'demurrage_currency' => 'USD',
            'claim_time_bar_days' => '90',
        ], $overrides);
    }

    #[Test]
    public function a_charter_party_stores_structured_laytime_and_demurrage_terms(): void
    {
        $owner = $this->counterparty($this->atlas, 'Aurora Maritime', CounterpartyType::Shipowner);

        $this->actingAs($this->commercial)->post('/contracts', $this->charterParty($owner, ['company_id' => Company::factory()->create()->id]))
            ->assertSessionHasNoErrors()->assertRedirect();

        $contract = $this->tenant()->runForCompany($this->atlas, fn () => Contract::query()->sole());
        $this->assertSame($this->atlas->id, $contract->company_id);
        $this->assertSame('18500000.000', $contract->quantity_base);
        $this->assertSame('8000000.000', $contract->discharge_rate_base);
        $this->assertSame(LaytimeBasis::Shinc, $contract->laytime_basis);
        $this->assertSame('18000.0000', $contract->demurrage_rate_per_day);
        $this->assertSame('USD', $contract->demurrageRate()?->currency);
        $this->assertSame(90, $contract->claim_time_bar_days);
        $this->assertSame('55.50', $contract->laytime_allowed_hours);

        $this->actingAs($this->commercial)->get("/contracts/{$contract->ulid}")
            ->assertOk()
            ->assertSee('$18,000.00')
            ->assertSee('8,000 t')
            ->assertSee('18,500.000 t ± 10 %');
        $this->actingAs($this->commercial)->get("/contracts/{$contract->ulid}/edit")->assertOk()->assertSee('value="8000"', false);
    }

    #[Test]
    public function prices_keep_their_original_currency_and_precision(): void
    {
        $buyer = $this->counterparty($this->atlas, 'Iskenderun Steel Works', CounterpartyType::Buyer);

        $this->actingAs($this->commercial)->post('/contracts', [
            'contract_type' => 'sales', 'reference' => 'S-001', 'status' => 'active', 'counterparty' => $buyer->ulid,
            'commodity' => $this->coal->ulid, 'incoterm' => 'CFR', 'price_basis' => 'fixed',
            'unit_price' => '132.3750', 'price_currency' => 'EUR', 'price_unit' => 't',
        ])->assertSessionHasNoErrors();

        $contract = $this->tenant()->runForCompany($this->atlas, fn () => Contract::query()->sole());
        $this->assertSame('132.3750', $contract->unit_price);
        $this->assertSame('EUR', $contract->unitPrice()?->currency);

        $this->actingAs($this->commercial)->post('/contracts', [
            'contract_type' => 'sales', 'reference' => 'S-002', 'status' => 'active', 'counterparty' => $buyer->ulid,
            'unit_price' => '132.37501', 'price_currency' => 'XAU', 'price_unit' => 't',
        ])->assertSessionHasErrors(['unit_price', 'price_currency']);
    }

    #[Test]
    public function commercial_invariants_are_enforced(): void
    {
        $owner = $this->counterparty($this->atlas, 'Aurora Maritime', CounterpartyType::Shipowner);
        $supplierOnly = $this->counterparty($this->atlas, 'Mediterranean Coal', CounterpartyType::Supplier);

        $cases = [
            'counterparty' => ['counterparty' => $supplierOnly->ulid],
            'claim_time_bar_days' => ['claim_time_bar_days' => ''],
            'demurrage_currency' => ['demurrage_currency' => ''],
            'discharge_rate_unit' => ['discharge_rate_unit' => 'm3'],
            'quantity_unit' => ['quantity_unit' => 'pcs'],
            'price_formula' => ['price_basis' => 'formula', 'price_formula' => ''],
            'unit_price' => ['price_basis' => 'fixed'],
            'laycan_end' => ['laycan_end' => '2026-08-01'],
        ];

        foreach ($cases as $field => $overrides) {
            $this->actingAs($this->commercial)->post('/contracts', $this->charterParty($owner, ['reference' => 'CP-'.$field, ...$overrides]))
                ->assertSessionHasErrors($field);
        }

        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => Contract::query()->count()));
    }

    #[Test]
    public function an_index_linked_formula_is_recorded_verbatim(): void
    {
        $supplier = $this->counterparty($this->atlas, 'Mediterranean Coal', CounterpartyType::Supplier);

        $this->actingAs($this->commercial)->post('/contracts', [
            'contract_type' => 'purchase', 'reference' => 'P-API2', 'status' => 'active', 'counterparty' => $supplier->ulid,
            'commodity' => $this->coal->ulid, 'incoterm' => 'FOB', 'load_port' => $this->taranto->ulid,
            'price_basis' => 'formula', 'price_formula' => 'API2 monthly average of BL month + USD 2.50/t',
        ])->assertSessionHasNoErrors();

        $contract = $this->tenant()->runForCompany($this->atlas, fn () => Contract::query()->sole());
        $this->assertSame('API2 monthly average of BL month + USD 2.50/t', $contract->price_formula);
        $this->assertNull($contract->unit_price);
    }

    #[Test]
    public function records_of_other_companies_are_neither_visible_nor_referable(): void
    {
        $rival = Company::factory()->create();
        $rivalOwner = $this->counterparty($rival, 'Rival Owner', CounterpartyType::Shipowner);
        $rivalCommercial = $this->memberWithRole($rival, SystemRole::CommercialManager);
        $this->actingAs($rivalCommercial)->post('/contracts', $this->charterParty($rivalOwner, ['reference' => 'RIVAL-SECRET-CP']))->assertSessionHasNoErrors();
        $foreign = $this->tenant()->runForCompany($rival, fn () => Contract::query()->sole());
        $foreignOperation = $this->operation($rival);

        $this->actingAs($this->commercial)->get('/contracts')->assertDontSee('RIVAL-SECRET-CP');
        $this->actingAs($this->commercial)->get("/contracts/{$foreign->ulid}")->assertNotFound();
        $this->actingAs($this->commercial)->put("/contracts/{$foreign->ulid}", $this->charterParty($rivalOwner))->assertNotFound();
        $this->actingAs($this->commercial)->post("/contracts/{$foreign->ulid}/operations", ['operation' => $this->operation($this->atlas)->ulid])->assertNotFound();

        // Using a foreign counterparty in our own contract.
        $this->actingAs($this->commercial)->post('/contracts', $this->charterParty($rivalOwner, ['reference' => 'OURS']))->assertSessionHasErrors('counterparty');

        // Linking our contract to a foreign operation.
        $owner = $this->counterparty($this->atlas, 'Aurora Maritime', CounterpartyType::Shipowner);
        $this->actingAs($this->commercial)->post('/contracts', $this->charterParty($owner))->assertSessionHasNoErrors();
        $ours = $this->tenant()->runForCompany($this->atlas, fn () => Contract::query()->sole());
        $this->actingAs($this->commercial)->post("/contracts/{$ours->ulid}/operations", ['operation' => $foreignOperation->ulid])->assertNotFound();
        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => $ours->operations()->count()));
    }

    #[Test]
    public function contracts_link_to_operations_of_the_same_commodity_and_are_audited(): void
    {
        $owner = $this->counterparty($this->atlas, 'Aurora Maritime', CounterpartyType::Shipowner);
        $this->actingAs($this->commercial)->post('/contracts', $this->charterParty($owner))->assertSessionHasNoErrors();
        $contract = $this->tenant()->runForCompany($this->atlas, fn () => Contract::query()->sole());
        $aurora = $this->operation($this->atlas, reference: 'OP-AURORA');
        $wheat = $this->operation($this->atlas, $this->tenant()->runAsSystem(fn () => Commodity::query()->where('name', 'Wheat')->sole()), 'OP-WHEAT');

        $this->actingAs($this->commercial)->post("/contracts/{$contract->ulid}/operations", ['operation' => $wheat->ulid])
            ->assertSessionHasErrors(['operation' => __('contracts.errors.commodity_mismatch')]);
        $this->actingAs($this->commercial)->post("/contracts/{$contract->ulid}/operations", ['operation' => $aurora->ulid])->assertSessionHasNoErrors();

        $this->actingAs($this->commercial)->get("/operations/{$aurora->ulid}")->assertSee('CP-AUR-2026-07');
        $this->assertCount(1, $this->auditEntries(AuditEvent::ContractLinked));

        $this->actingAs($this->commercial)->delete("/contracts/{$contract->ulid}/operations/{$aurora->ulid}")->assertRedirect();
        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => $contract->operations()->count()));
        $this->assertCount(1, $this->auditEntries(AuditEvent::ContractUnlinked));
    }

    #[Test]
    public function the_signed_original_is_attached_as_a_private_document(): void
    {
        Storage::fake('documents');
        $owner = $this->counterparty($this->atlas, 'Aurora Maritime', CounterpartyType::Shipowner);
        $this->actingAs($this->commercial)->post('/contracts', $this->charterParty($owner))->assertSessionHasNoErrors();
        $contract = $this->tenant()->runForCompany($this->atlas, fn () => Contract::query()->sole());

        $pdf = UploadedFile::fake()->createWithContent('CP signed.pdf', "%PDF-1.4\n% charter party\n%%EOF");
        $this->actingAs($this->commercial)->post('/documents', ['documentable_type' => 'contract', 'documentable' => $contract->ulid, 'document_type' => 'charter_party', 'file' => $pdf])
            ->assertSessionHasNoErrors();

        $document = $this->tenant()->runForCompany($this->atlas, fn () => Document::query()->sole());
        $this->assertSame('contract', $document->documentable_type);
        $this->actingAs($this->commercial)->get("/contracts/{$contract->ulid}")->assertSee('CP signed.pdf');
        $this->actingAs($this->commercial)->get("/documents/{$document->ulid}/download")->assertOk();

        // Access to a contract document follows access to the contract.
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get("/documents/{$document->ulid}/download")->assertForbidden();
    }

    #[Test]
    public function permissions_decide_who_reads_and_writes_contracts(): void
    {
        $owner = $this->counterparty($this->atlas, 'Aurora Maritime', CounterpartyType::Shipowner);
        $this->actingAs($this->commercial)->post('/contracts', $this->charterParty($owner))->assertSessionHasNoErrors();
        $contract = $this->tenant()->runForCompany($this->atlas, fn () => Contract::query()->sole());

        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);

        $this->actingAs($operations)->get("/contracts/{$contract->ulid}")->assertOk()->assertDontSee(__('contracts.edit'));
        $this->actingAs($operations)->put("/contracts/{$contract->ulid}", $this->charterParty($owner))->assertForbidden();
        $this->actingAs($operations)->post("/contracts/{$contract->ulid}/operations", ['operation' => $this->operation($this->atlas)->ulid])->assertForbidden();
        $this->actingAs($field)->get('/contracts')->assertForbidden();
    }
}
