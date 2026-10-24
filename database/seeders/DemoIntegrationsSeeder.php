<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Integrations\Actions\PrepareErpExport;
use App\Domain\Integrations\Enums\ErpExportKind;
use App\Domain\Integrations\Enums\ErpExportStatus;
use App\Domain\Integrations\Enums\InboundStatus;
use App\Domain\Integrations\Enums\IntegrationOutcome;
use App\Domain\Integrations\Enums\ScreeningOutcome;
use App\Domain\Integrations\Services\InboundAddress;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\InboundAttachment;
use App\Models\InboundMessage;
use App\Models\IntegrationCall;
use App\Models\Operation;
use App\Models\SanctionsScreening;
use App\Models\User;
use App\Models\Vessel;
use App\Models\VesselPositionReport;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * What the integration screens look like once they have been used: a screened counterparty list with one match
 * somebody cleared, a vessel position with its age, e-mail that arrived (one filed, one waiting), an accounting
 * batch already delivered and one prepared, and the call log behind all of it.
 *
 * Seeded records of past runs — nothing here calls anyone, which is also true of a fresh installation.
 */
class DemoIntegrationsSeeder extends Seeder
{
    public function run(TenantContext $tenant, InboundAddress $addresses, PrepareErpExport $prepare): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $owner = User::query()->where('email', 'owner@atlas-commodities.test')->sole();
        $operations = User::query()->where('email', 'operations@atlas-commodities.test')->sole();
        $addresses->token($atlas);

        $tenant->runForCompany($atlas, function () use ($atlas, $owner, $operations, $prepare): void {
            $now = CarbonImmutable::now('UTC');
            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();

            // Screening: most parties are clean, one matched a list and a person cleared it with a reason.
            $screened = [
                ['Mediterranean Coal Trading', ScreeningOutcome::Clear, null],
                ['Iskenderun Steel Works', ScreeningOutcome::Clear, null],
                ['Anadolu Lojistik', ScreeningOutcome::Clear, null],
                ['Hatay Nakliyat', ScreeningOutcome::Clear, null],
                ['Levant Survey Services', ScreeningOutcome::Clear, null],
                ['Hatay Port Agency', ScreeningOutcome::Clear, null],
                ['Körfez Stevedoring', ScreeningOutcome::Clear, null],
                ['Ege Freight Brokers', ScreeningOutcome::Clear, null],
                ['Marmara Bulk Carriers', ScreeningOutcome::Clear, null],
                ['Danubia Minerals', ScreeningOutcome::Clear, null],
                ['Pontus Agri Trading', ScreeningOutcome::Clear, null],
                ['Çukurova Flour Mills', ScreeningOutcome::Clear, null],
                ['Aurora Maritime', ScreeningOutcome::Cleared, [
                    'name' => 'Aurora Maritime Services LLC', 'list' => 'OFAC SDN', 'reason' => 'name_contained',
                    'identifier' => null, 'programme' => 'SHIPPING',
                ]],
            ];
            foreach ($screened as $index => [$name, $outcome, $match]) {
                $party = Counterparty::query()->where('name', $name)->first();
                if ($party === null) {
                    continue;
                }
                $screening = new SanctionsScreening;
                $screening->forceFill([
                    'company_id' => $atlas->id,
                    'subject_type' => $party->getMorphClass(),
                    'subject_id' => $party->id,
                    'screened_name' => $party->legal_name ?? $party->name,
                    'provider' => 'file',
                    'list_version' => 'b41f7c9a2e05',
                    'outcome' => $outcome,
                    'match_count' => $match === null ? 0 : 1,
                    'matches' => $match === null ? null : [$match],
                    'cleared_reason' => $outcome === ScreeningOutcome::Cleared
                        ? 'Same trading name, different company: the listed entity is registered in another country and has a different IMO owner code. Checked against the charter party and the owner registry.'
                        : null,
                    'cleared_by_user_id' => $outcome === ScreeningOutcome::Cleared ? $owner->id : null,
                    'cleared_at' => $outcome === ScreeningOutcome::Cleared ? $now->subDays(2) : null,
                    'screened_by_user_id' => $owner->id,
                    'screened_at' => $now->subDays(3)->addMinutes($index),
                    'created_at' => $now->subDays(3)->addMinutes($index),
                    'updated_at' => $now->subDays(2),
                ])->save();
            }

            // Every ship we work with, screened by IMO number against the same list: all clear.
            foreach (Vessel::query()->orderBy('id')->get() as $index => $vessel) {
                $screening = new SanctionsScreening;
                $screening->forceFill([
                    'company_id' => $atlas->id,
                    'subject_type' => $vessel->getMorphClass(),
                    'subject_id' => $vessel->id,
                    'screened_name' => $vessel->name,
                    'provider' => 'file',
                    'list_version' => 'b41f7c9a2e05',
                    'outcome' => ScreeningOutcome::Clear,
                    'match_count' => 0,
                    'matches' => null,
                    'screened_by_user_id' => $owner->id,
                    'screened_at' => $now->subDays(3)->addMinutes(30 + $index),
                    'created_at' => $now->subDays(3)->addMinutes(30 + $index),
                    'updated_at' => $now->subDays(3)->addMinutes(30 + $index),
                ])->save();
            }

            // A position for each vessel that is still sailing, with the provider's own timestamp.
            foreach ([
                ['MV Aurora', 36.5901, 36.1731, 0.2, 0.0, 'TRISK', 'Moored', 35],
                ['MV Levant Star', 36.5884, 36.1752, 0.1, 0.0, 'TRISK', 'Moored', 40],
                // Her last sighting, from when she was last on an operation: shown with its age, not refreshed.
                ['MV Ege Trader', 36.6408, 36.0112, 0.0, 0.0, 'TRISK', 'At anchor', 33 * 1440],
                // The two ships of the split cargo: one sailed away after discharging, one is still at anchor.
                ['MV Toros', 37.9402, 27.2681, 10.4, 271.0, 'ITTAR', 'Under way using engine', 140],
                ['MV Kilikya', 36.6612, 35.9955, 0.0, 0.0, 'TRISK', 'At anchor', 60],
            ] as [$vesselName, $lat, $lon, $speed, $course, $destination, $status, $ageMinutes]) {
                $vessel = Vessel::query()->where('name', $vesselName)->first();
                if ($vessel === null) {
                    continue;
                }
                $report = new VesselPositionReport;
                $report->forceFill([
                    'company_id' => $atlas->id,
                    'vessel_id' => $vessel->id,
                    'latitude' => $lat,
                    'longitude' => $lon,
                    'speed_knots' => $speed,
                    'course_degrees' => $course,
                    'destination' => $destination,
                    'navigational_status' => $status,
                    'eta' => $now->addHours(14),
                    'reported_at' => $now->subMinutes($ageMinutes),
                    'fetched_at' => $now->subMinutes(max(0, $ageMinutes - 5)),
                    'provider' => 'ais',
                    'created_at' => $now->subMinutes($ageMinutes),
                    'updated_at' => $now->subMinutes($ageMinutes),
                ])->save();
            }

            // E-mail: one that named its operation and filed itself, one waiting for a person.
            $filed = $this->message($atlas, 'agent@hatay-agency.example', 'Onur Aydın',
                'MV Aurora — OP-2026-0001 draft survey report', InboundStatus::Filed, 'OP-2026-0001', $aurora->id, 1, $operations, $now->subHours(20));
            $this->attachment($atlas, $filed, 'draft-survey-iskenderun.pdf', 'application/pdf', 412_308, InboundStatus::Filed);

            $waiting = $this->message($atlas, 'accounts@anadolu-lojistik.example', 'Mehmet Kara',
                'Invoices for last week', InboundStatus::Pending, null, null, 2, null, $now->subHours(4));
            $this->attachment($atlas, $waiting, 'AL-2026-1191.pdf', 'application/pdf', 96_144, InboundStatus::Pending);
            $this->attachment($atlas, $waiting, 'AL-2026-1192.pdf', 'application/pdf', 94_882, InboundStatus::Pending);

            // Accounting: one batch already delivered, one prepared and waiting to go.
            $delivered = $prepare($owner, ErpExportKind::Invoices, $now->subDays(30), $now->subDays(1));
            $delivered->forceFill([
                'status' => ErpExportStatus::Delivered,
                'endpoint' => 'https://erp.atlas-commodities.test/api/batches',
                'delivery_attempts' => 1,
                'delivered_at' => $now->subHours(18),
            ])->save();
            $prepare($owner, ErpExportKind::Costs, $now->subDays(30), $now->subDays(1));

            // The call log behind the week.
            /** @var list<array{string, string, string, IntegrationOutcome, string, int, int, int, string|null, string|null}> $calls */
            $calls = [
                ['exchange_rates', 'TCMB', 'fetch', IntegrationOutcome::Succeeded, $now->subDay()->toDateString(), 23, 1, 412, null, null],
                ['exchange_rates', 'TCMB', 'fetch', IntegrationOutcome::Empty, $now->subDays(2)->toDateString(), 0, 1, 268, null, null],
                ['exchange_rates', 'TCMB', 'fetch', IntegrationOutcome::Failed, $now->subDays(4)->toDateString(), 0, 1, 20_041, 'integrations.errors.transport', 'HTTP 504'],
                ['vessel_positions', 'ais', 'position', IntegrationOutcome::Succeeded, 'MV Aurora', 1, 0, 611, null, null],
                ['sanctions', 'file', 'screen', IntegrationOutcome::Empty, 'Mediterranean Coal Trading', 0, 3, 38, null, null],
                ['sanctions', 'file', 'screen', IntegrationOutcome::Succeeded, 'Aurora Maritime Ltd.', 1, 3, 41, null, null],
                ['erp_export', 'erp', 'deliver', IntegrationOutcome::Succeeded, $delivered->ulid, $delivered->item_count, 0, 1_204, null, null],
            ];

            foreach ($calls as [$integration, $provider, $operation, $outcome, $subject, $items, $daysAgo, $latency, $errorKey, $errorDetail]) {
                $call = new IntegrationCall;
                $call->forceFill([
                    'company_id' => $integration === 'exchange_rates' ? null : $atlas->id,
                    'user_id' => $integration === 'exchange_rates' ? null : $owner->id,
                    'integration' => $integration,
                    'provider' => $provider,
                    'operation' => $operation,
                    'outcome' => $outcome,
                    'subject' => $subject,
                    'items' => $items,
                    'latency_ms' => $latency,
                    'error_key' => $errorKey,
                    'error_detail' => $errorDetail,
                    'created_at' => $now->subDays($daysAgo)->subMinutes(random_int(1, 300)),
                    'updated_at' => $now->subDays($daysAgo),
                ])->save();
            }
        });
    }

    private function message(
        Company $company,
        string $from,
        string $fromName,
        string $subject,
        InboundStatus $status,
        ?string $reference,
        ?int $operationId,
        int $attachments,
        ?User $handledBy,
        CarbonImmutable $at,
    ): InboundMessage {
        $message = new InboundMessage;
        $message->forceFill([
            'company_id' => $company->id,
            'provider_message_id' => Str::lower((string) Str::ulid()),
            'from_address' => $from,
            'from_name' => $fromName,
            'subject' => $subject,
            'status' => $status,
            'matched_reference' => $reference,
            'operation_id' => $operationId,
            'attachment_count' => $attachments,
            'handled_by_user_id' => $handledBy?->id,
            'handled_at' => $handledBy !== null ? $at->addMinutes(3) : null,
            'received_at' => $at,
            'created_at' => $at,
            'updated_at' => $at,
        ])->save();

        return $message;
    }

    private function attachment(Company $company, InboundMessage $message, string $filename, string $mime, int $size, InboundStatus $status): void
    {
        $attachment = new InboundAttachment;
        $attachment->forceFill([
            'company_id' => $company->id,
            'inbound_message_id' => $message->id,
            'filename' => $filename,
            'mime_type' => $mime,
            'size_bytes' => $size,
            'sha256' => hash('sha256', $filename.$size),
            'storage_path' => $company->id.'/'.Str::lower((string) Str::ulid()).'/held.bin',
            'status' => $status,
            'created_at' => $message->received_at,
            'updated_at' => $message->received_at,
        ])->save();
    }
}
