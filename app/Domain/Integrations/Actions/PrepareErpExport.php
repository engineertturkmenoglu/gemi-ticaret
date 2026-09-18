<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Actions;

use App\Domain\Integrations\Enums\ErpExportKind;
use App\Domain\Integrations\Enums\ErpExportStatus;
use App\Domain\Integrations\Exceptions\NothingToExport;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Models\Cost;
use App\Models\ErpExport;
use App\Models\ErpExportItem;
use App\Models\Invoice;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Str;

/**
 * Builds a batch for an accounting system and keeps exactly what was built.
 *
 * Only settled facts leave: invoices that have been issued, approved or paid — never a draft — and cost lines
 * that are confirmed or settled. A record leaves once; the claim is a unique row, so two people preparing an
 * export at the same time cannot send the same invoice twice.
 *
 * The payload is deterministic: ordered, money as decimal strings, times as UTC ISO. The same records always
 * produce the same bytes, so the digest means something.
 */
final readonly class PrepareErpExport
{
    public const string INTEGRATION = 'erp_export';

    private const string FORMAT_VERSION = 'cargoflow.erp@1';

    public function __construct(
        private TenantContext $tenant,
        private Filesystems $filesystems,
        private ConnectionInterface $db,
    ) {}

    /**
     * @throws NothingToExport
     */
    public function __invoke(User $actor, ErpExportKind $kind, CarbonImmutable $from, CarbonImmutable $to): ErpExport
    {
        $company = $this->tenant->requireCompany();
        $rows = $kind === ErpExportKind::Invoices
            ? $this->invoices($from, $to)
            : $this->costs($from, $to);

        if ($rows === []) {
            throw new NothingToExport;
        }

        $ulid = Str::lower((string) Str::ulid());
        $payload = [
            'format' => self::FORMAT_VERSION,
            'export' => $ulid,
            'company' => ['ulid' => $company->ulid, 'name' => $company->name, 'reporting_currency' => $company->reporting_currency],
            'kind' => $kind->value,
            'period' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'prepared_at' => CarbonImmutable::now('UTC')->toIso8601String(),
            'items' => array_map(fn (array $row) => $row['data'], $rows),
        ];

        $body = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $checksum = hash('sha256', $body);
        $signature = hash_hmac('sha256', $body, (string) config('cargoflow.integrations.erp_secret', ''));
        $path = $company->ulid.'/'.$ulid.'.json';

        return $this->db->transaction(function () use ($actor, $company, $kind, $from, $to, $rows, $ulid, $body, $checksum, $signature, $path): ErpExport {
            $this->filesystems->disk('exports')->put($path, $body);

            $export = new ErpExport;
            $export->forceFill([
                'ulid' => $ulid,
                'company_id' => $company->id,
                'kind' => $kind,
                'period_from' => $from->toDateString(),
                'period_to' => $to->toDateString(),
                'status' => ErpExportStatus::Prepared,
                'item_count' => count($rows),
                'checksum' => $checksum,
                'signature' => $signature,
                'storage_path' => $path,
                'size_bytes' => strlen($body),
                'endpoint' => ($endpoint = trim((string) config('cargoflow.integrations.erp_endpoint', ''))) !== '' ? $endpoint : null,
                'created_by_user_id' => $actor->id,
            ])->save();

            foreach ($rows as $row) {
                $item = new ErpExportItem;
                $item->forceFill([
                    'company_id' => $company->id,
                    'erp_export_id' => $export->id,
                    'subject_type' => $row['subject_type'],
                    'subject_id' => $row['subject_id'],
                ])->save();
            }

            return $export;
        });
    }

    /**
     * @return list<array{subject_type: string, subject_id: int, data: array<string, mixed>}>
     */
    private function invoices(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = [];
        $invoices = Invoice::query()
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Approved, InvoiceStatus::Paid])
            ->whereBetween('issue_date', [$from->toDateString(), $to->toDateString()])
            ->whereNotIn('id', $this->alreadySent('invoice'))
            ->with(['lines', 'counterparty:id,name,tax_number', 'operation:id,reference'])
            ->orderBy('issue_date')->orderBy('id')->get();

        foreach ($invoices as $invoice) {
            $rows[] = [
                'subject_type' => $invoice->getMorphClass(),
                'subject_id' => $invoice->id,
                'data' => [
                    'type' => 'invoice',
                    'reference' => $invoice->ulid,
                    'number' => $invoice->number,
                    'direction' => $invoice->direction->value,
                    'stage' => $invoice->stage->value,
                    'status' => $invoice->status->value,
                    'operation' => $invoice->operation->reference,
                    'counterparty' => ['name' => $invoice->counterparty->name, 'tax_number' => $invoice->counterparty->tax_number],
                    'issue_date' => $invoice->issue_date->toDateString(),
                    'due_date' => $invoice->due_date?->toDateString(),
                    'currency' => $invoice->currency,
                    'subtotal' => $invoice->subtotal,
                    'tax_amount' => $invoice->tax_amount,
                    'total' => $invoice->total,
                    'lines' => $invoice->lines->map(fn ($line) => [
                        'category' => $line->category->value,
                        'description' => $line->description,
                        'quantity_base' => $line->quantity_base,
                        'unit' => $line->unit,
                        'unit_price' => $line->unit_price,
                        'amount' => $line->amount,
                    ])->all(),
                ],
            ];
        }

        return $rows;
    }

    /**
     * @return list<array{subject_type: string, subject_id: int, data: array<string, mixed>}>
     */
    private function costs(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = [];
        $costs = Cost::query()
            ->whereIn('status', ['confirmed', 'settled'])
            ->whereBetween('incurred_on', [$from->toDateString(), $to->toDateString()])
            ->whereNotIn('id', $this->alreadySent('cost'))
            ->with(['counterparty:id,name,tax_number', 'operation:id,reference'])
            ->orderBy('incurred_on')->orderBy('id')->get();

        foreach ($costs as $cost) {
            $rows[] = [
                'subject_type' => $cost->getMorphClass(),
                'subject_id' => $cost->id,
                'data' => [
                    'type' => 'cost',
                    'reference' => $cost->ulid,
                    'operation' => $cost->operation->reference,
                    'category' => $cost->category->value,
                    'status' => $cost->status->value,
                    'source' => $cost->source->value,
                    'description' => $cost->description,
                    'counterparty' => $cost->counterparty?->name,
                    'incurred_on' => $cost->incurred_on->toDateString(),
                    'currency' => $cost->currency,
                    'amount' => $cost->amount,
                    'is_credit' => $cost->category->isCredit(),
                ],
            ];
        }

        return $rows;
    }

    /**
     * @return array<int, int>
     */
    private function alreadySent(string $morph): array
    {
        return ErpExportItem::query()->where('subject_type', $morph)->pluck('subject_id')->map(fn ($id) => (int) $id)->values()->toArray();
    }
}
