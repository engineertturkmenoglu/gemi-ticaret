<?php

declare(strict_types=1);

namespace App\Domain\Search\Services;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Logistics\Services\IdentifierNormalizer;
use App\Domain\Search\ValueObjects\SearchHit;
use App\Models\CaseFile;
use App\Models\Counterparty;
use App\Models\Invoice;
use App\Models\Operation;
use App\Models\TransportLeg;
use App\Models\User;
use App\Models\Vessel;

/**
 * One box for the things people actually have in their hand: a truck plate, a bill of lading, an
 * invoice number, a vessel name, a company. Everything is tenant-scoped by the models themselves and
 * filtered by what the person may see, so search can never become a way around a permission.
 */
final readonly class GlobalSearch
{
    private const int PER_TYPE = 5;

    public function __construct(private IdentifierNormalizer $normalizer) {}

    /**
     * @return array<string, list<SearchHit>>
     */
    public function find(string $term, ?User $user): array
    {
        $term = trim($term);
        if ($user === null || mb_strlen($term) < 2) {
            return [];
        }

        $like = '%'.addcslashes($term, '%_\\').'%';
        $results = [];

        if ($user->can(Permission::OperationsView->value)) {
            $operations = Operation::query()
                ->where(fn ($q) => $q->where('reference', 'like', $like)->orWhere('title', 'like', $like)
                    ->orWhereHas('vessel', fn ($v) => $v->where('name', 'like', $like)))
                ->with(['vessel:id,name', 'commodity:id,name'])
                ->orderByDesc('id')->limit(self::PER_TYPE)->get()
                ->map(fn (Operation $operation) => new SearchHit(
                    'operations',
                    $operation->reference,
                    trim(($operation->vessel === null ? __('operations.no_vessel') : $operation->vessel->name).' · '.$operation->commodity->name),
                    route('operations.show', $operation),
                ))->all();
            $results['operations'] = $operations;

            // A plate, a waybill or a weighbridge ticket — what a driver hands over at the gate.
            $plate = $this->normalizer->normalize($term);
            $legs = TransportLeg::query()
                ->where(fn ($q) => $q->where('vehicle_identifier', 'like', '%'.$plate.'%')
                    ->orWhere('waybill_number', $term)
                    ->orWhereHas('measurements', fn ($m) => $m->where('ticket_number', $term)))
                ->with(['operation:id,ulid,reference'])
                ->orderByDesc('id')->limit(self::PER_TYPE)->get()
                ->map(fn (TransportLeg $leg) => new SearchHit(
                    'trips',
                    (string) $leg->vehicle_display,
                    $leg->operation->reference.' · #'.$leg->sequence.' · '.$leg->status->label(),
                    route('operations.trips.index', [$leg->operation, 'q' => $leg->vehicle_display]),
                ))->all();
            $results['trips'] = $legs;
        }

        if ($user->can(Permission::VesselsView->value)) {
            $results['vessels'] = Vessel::query()
                ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('imo_number', 'like', $like)->orWhere('mmsi', 'like', $like))
                ->orderBy('name')->limit(self::PER_TYPE)->get()
                ->map(fn (Vessel $vessel) => new SearchHit(
                    'vessels',
                    $vessel->name,
                    trim(($vessel->imo_number !== null ? 'IMO '.$vessel->imo_number.' · ' : '').$vessel->vessel_type->label()),
                    route('vessels.show', $vessel),
                ))->all();
        }

        if ($user->can(Permission::CounterpartiesView->value)) {
            $results['counterparties'] = Counterparty::query()
                ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('legal_name', 'like', $like)->orWhere('tax_number', 'like', $like))
                ->orderBy('name')->limit(self::PER_TYPE)->get()
                ->map(fn (Counterparty $counterparty) => new SearchHit(
                    'counterparties',
                    $counterparty->name,
                    (string) ($counterparty->country_code ?? ''),
                    route('counterparties.show', $counterparty),
                ))->all();
        }

        if ($user->can(Permission::FinanceView->value)) {
            $results['invoices'] = Invoice::query()
                ->where('number', 'like', $like)
                ->with(['counterparty:id,name'])
                ->orderByDesc('id')->limit(self::PER_TYPE)->get()
                ->map(fn (Invoice $invoice) => new SearchHit(
                    'invoices',
                    $invoice->number,
                    $invoice->counterparty->name.' · '.$invoice->status->label(),
                    route('invoices.show', $invoice),
                ))->all();
        }

        if ($user->can(Permission::CasesView->value)) {
            $results['cases'] = CaseFile::query()
                ->where(fn ($q) => $q->where('reference', 'like', $like)->orWhere('title', 'like', $like))
                ->orderByDesc('id')->limit(self::PER_TYPE)->get()
                ->map(fn (CaseFile $case) => new SearchHit(
                    'cases',
                    $case->reference,
                    $case->title.' · '.$case->status->label(),
                    route('cases.show', $case),
                ))->all();
        }

        return array_map(
            fn (array $hits): array => array_values($hits),
            array_filter($results, fn (array $hits): bool => $hits !== []),
        );
    }
}
