<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\CargoHandling;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Counterparty\Actions\SaveContact;
use App\Domain\Counterparty\Actions\SaveCounterparty;
use App\Domain\Counterparty\DTOs\ContactData;
use App\Domain\Counterparty\DTOs\CounterpartyData;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Finance\Actions\SaveCost;
use App\Domain\Finance\DTOs\CostData;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Integrations\Enums\ScreeningOutcome;
use App\Domain\Laytime\Actions\SaveLaytimeCalculation;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Actions\RecordDischargeReport;
use App\Domain\Operation\Actions\SaveOperation;
use App\Domain\Operation\Actions\TransitionOperation;
use App\Domain\Operation\Actions\VoidDischargeReport;
use App\Domain\Operation\DTOs\DischargeReportData;
use App\Domain\Operation\DTOs\OperationData;
use App\Domain\Operation\Enums\DischargeReportSource;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Vessel\Actions\SaveVessel;
use App\Domain\Vessel\DTOs\VesselData;
use App\Domain\Vessel\Enums\VesselType;
use App\Domain\Vessel\ValueObjects\ImoNumber;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\Port;
use App\Models\SanctionsScreening;
use App\Models\SofEventType;
use App\Models\User;
use App\Models\Vessel;
use App\Models\VesselPositionReport;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoClock;
use Database\Seeders\Support\DemoDocuments;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The buyer's own logistics: Russian steam coal bought FOB Novorossiysk, carried to Iskenderun on a chartered Supramax
 * and sold CFR to a power plant that trucks it away itself. Atlas runs no truck here — the discharge is followed from
 * the port's own reports instead: the agent's every six hours, a surveyor's tally in between, and a stevedore's figure
 * that double-counted a hold and was withdrawn with its reason.
 *
 * Additive and idempotent (`db:seed --class=DemoBuyerLogisticsSeeder` on an existing demo database): the counterparties
 * are found by name, the vessel by IMO, and the operation is skipped when it is already on file. The voyage is recorded
 * at the moments it happened (DemoClock), so its lifecycle and its audit entries carry those times.
 */
class DemoBuyerLogisticsSeeder extends Seeder
{
    public const string TITLE = 'MV Euxine Venture — Russian steam coal';

    private const string BL = '33000';

    /** Discharge commenced this many hours ago; a weather stop of six hours came fourteen hours in. */
    private const int COMMENCED_HOURS_AGO = 52;

    /** Tonnes an hour while the grabs are working: about 11.7 kt a working day. */
    private const int TONNES_PER_HOUR = 488;

    public function run(TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();

        $tenant->runForCompany($atlas, function () use ($atlas): void {
            if (Operation::query()->where('title', self::TITLE)->exists()) {
                return;
            }
            // All or nothing, so a run that fails half-way leaves nothing for the next run to skip over.
            DB::transaction(fn () => $this->voyage($atlas, CarbonImmutable::now('UTC')->startOfHour()));
        });
    }

    private function voyage(Company $atlas, CarbonImmutable $now): void
    {
        $operations = $this->user('operations');
        $commercial = $this->user('commercial');
        $port = $this->user('port');
        $supplier = $this->supplier();
        $buyer = $this->buyer();
        $vessel = $this->vessel();
        $coal = Commodity::query()->where('name', 'Steam coal')->sole();
        $novorossiysk = Port::query()->where('unlocode', 'RUNVS')->sole();
        $iskenderun = Port::query()->where('unlocode', 'TRISK')->sole();

        $commenced = $now->subHours(self::COMMENCED_HOURS_AGO);
        $arrived = $commenced->subHours(30);
        $loaded = $arrived->subDays(4)->setTime(9, 0);
        $type = fn (string $code): SofEventType => SofEventType::query()->whereNull('company_id')->where('code', $code)->sole();

        // Fixed a month before she loaded: the purchase, the charter and the sale to the power plant.
        $operation = DemoClock::at($loaded->subDays(30), function () use ($operations, $commercial, $supplier, $buyer, $vessel, $coal, $novorossiysk, $iskenderun, $loaded, $arrived): Operation {
            $operation = app(SaveOperation::class)($operations, new OperationData(
                commodity: $coal, loadPort: $novorossiysk, dischargePort: $iskenderun, vessel: $vessel,
                supplier: $supplier, buyer: $buyer, agent: $this->party('Hatay Port Agency'),
                blQuantityValue: self::BL, blQuantityUnit: UnitOfMeasure::MetricTonne, blDate: $loaded->startOfDay(),
                laycanStart: $loaded->subDays(3)->startOfDay(), laycanEnd: $loaded->addDay()->startOfDay(), etaDischarge: $arrived, title: self::TITLE,
                notes: 'Sold CFR Iskenderun: the buyer takes the cargo over the ship\'s rail and trucks it to the power plant with its own haulier. We follow the discharge from the port\'s reports.',
            ));

            foreach ([
                new ContractData(
                    type: ContractType::Purchase, reference: 'ABS-ATL-2026-007', status: ContractStatus::Active, counterparty: $supplier, commodity: $coal,
                    contractDate: $loaded->subDays(32)->startOfDay(), incoterm: Incoterm::FOB, loadPort: $novorossiysk,
                    laycanStart: $loaded->subDays(3)->startOfDay(), laycanEnd: $loaded->addDay()->startOfDay(),
                    quantity: self::BL, quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                    priceBasis: PriceBasis::Fixed, unitPrice: '78.5000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                    notes: 'Kuzbass steam coal, 6,000 kcal/kg NAR basis. Quality and weight by independent survey at the load port, final. Payment against documents.',
                ),
                new ContractData(
                    type: ContractType::VoyageCharter, reference: 'CP-EUXINE-2026-10', status: ContractStatus::Active, counterparty: $this->party('Aurora Maritime'), commodity: $coal,
                    contractDate: $loaded->subDays(28)->startOfDay(), loadPort: $novorossiysk, dischargePort: $iskenderun,
                    laycanStart: $loaded->subDays(3)->startOfDay(), laycanEnd: $loaded->addDay()->startOfDay(),
                    quantity: self::BL, quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '5',
                    dischargeRate: '10000', dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 6,
                    demurrageRatePerDay: '17500', despatchRatePerDay: '8750', demurrageCurrency: 'USD', claimTimeBarDays: 90,
                    notes: 'Gencon 94, FIOS. Freight 21.75 USD/t on bill of lading quantity via the Turkish Straits. Loading, stowing and discharge for charterers\' account. Discharge 10,000 t per day SHINC.',
                    cargoHandling: CargoHandling::FreeInOutStowed,
                ),
                new ContractData(
                    type: ContractType::Sales, reference: 'ATL-HEN-2026-014', status: ContractStatus::Active, counterparty: $buyer, commodity: $coal,
                    contractDate: $loaded->subDays(27)->startOfDay(), incoterm: Incoterm::CFR, loadPort: $novorossiysk, dischargePort: $iskenderun,
                    laycanStart: $loaded->subDays(3)->startOfDay(), laycanEnd: $loaded->addDay()->startOfDay(),
                    quantity: self::BL, quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                    priceBasis: PriceBasis::Fixed, unitPrice: '108.2500', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                    notes: 'CFR Iskenderun. Risk passes at the ship\'s rail; discharge is ours under the charter, and the buyer collects ex-quay with its own haulier to the plant. Bill of lading weight governs.',
                ),
            ] as $data) {
                $contract = app(SaveContract::class)($data);
                app(LinkContractToOperation::class)->link($commercial, $contract, $operation);
                DemoDocuments::forContract($commercial, $contract);
            }
            app(TransitionOperation::class)($operations, $operation, OperationStatus::Planned);
            app(TransitionOperation::class)($operations, $operation, OperationStatus::Nominated);

            return $operation;
        });

        // Novorossiysk: loaded in a day and a half, papers signed, sailed for the Straits.
        DemoClock::at($loaded->addHours(4), function () use ($operations, $port, $operation, $vessel, $loaded, $type): void {
            foreach ([
                ['arrived_roads', $loaded->subHours(52), null], ['nor_tendered', $loaded->subHours(51), null], ['all_fast', $loaded->subHours(40), null],
                ['commenced_cargo', $loaded->subHours(38), null], ['completed_cargo', $loaded->subHours(3), null],
                ['final_draft_survey', $loaded->subHours(3)->addMinutes(20), $loaded->subHour(), DataConfidence::Surveyor], ['sailed', $loaded->addHours(3), null],
            ] as $event) {
                [$code, $at, $end] = $event;
                app(RecordSofEvent::class)($port, $operation, new SofEventData($type($code), PortSide::Load, $at, $end, $event[3] ?? DataConfidence::Confirmed));
            }

            $survey = DemoDocuments::store($operations, $operation, DocumentType::DraftSurveyReport, 'bss-nvs-0918-draft-survey.pdf', 'Load port draft survey BSS-NVS-0918',
                DemoQuantitiesSeeder::surveyReport($vessel->name, 'Novorossiysk', 'BSS-NVS-0918', '33,061.400', '10.20', $loaded->subHour()));
            $papers = DemoDocuments::store($operations, $operation, DocumentType::BillOfLading, 'bl-nvs-isk-2219.pdf', 'Bill of lading NVS/ISK/2219',
                DemoQuantitiesSeeder::billOfLading($vessel->name, 'NVS/ISK/2219', '33,000', $loaded, 'Novorossiysk, Russia', 'Iskenderun, Türkiye', 'Steam coal in bulk'));
            app(RecordVesselFigure::class)($operations, $operation, new VesselFigureData(kind: VesselFigureKind::LoadDraftSurvey, quantity: '33061.400', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $loaded->subHour(), confidence: DataConfidence::Surveyor, moisturePct: '10.20', sourceDocument: $survey, reference: 'BSS-NVS-0918',
                notes: 'Independent survey appointed by the supplier, witnessed by our representative.'));
            app(RecordVesselFigure::class)($operations, $operation, new VesselFigureData(kind: VesselFigureKind::BillOfLading, quantity: self::BL, unit: UnitOfMeasure::MetricTonne,
                measuredAt: $loaded, confidence: DataConfidence::Confirmed, moisturePct: '10.20', sourceDocument: $papers, reference: 'NVS/ISK/2219'));
        });

        // Iskenderun: arrived, notice, alongside at berth 7, grabs going.
        $arrival = [['arrived_roads', $arrived, null], ['nor_tendered', $arrived->addMinutes(20), null], ['nor_accepted', $arrived->addHours(5), null],
            ['all_fast', $commenced->subHours(3), null], ['initial_draft_survey', $commenced->subHours(2)->subMinutes(30), $commenced->subMinutes(30)],
            ['commenced_cargo', $commenced, null]];
        foreach ([[$arrived, OperationStatus::Arrived], [$commenced->subHours(3), OperationStatus::Berthed], [$commenced, OperationStatus::Discharging]] as [$at, $status]) {
            DemoClock::at($at->addMinutes(15), function () use ($operations, $port, $operation, $status, $arrival, $at, $type): void {
                foreach ($arrival as [$code, $eventAt, $end]) {
                    if ($eventAt->lessThanOrEqualTo($at->addMinutes(10)) && ! $operation->sofEvents()->whereHas('type', fn ($q) => $q->where('code', $code))->where('port_side', PortSide::Discharge)->exists()) {
                        app(RecordSofEvent::class)($port, $operation, new SofEventData($type($code), PortSide::Discharge, $eventAt, $end, DataConfidence::Confirmed));
                    }
                }
                app(TransitionOperation::class)($operations, $operation, $status);
            });
        }

        $this->dischargeReports($operation, $commenced, $now, $type);

        app(SaveLaytimeCalculation::class)($commercial, $operation, PortSide::Discharge);
        $this->costs($operation, $loaded, $commenced);
        $this->sighting($atlas, $vessel, $now);
    }

    /**
     * The port's own count of the discharge: the agent every six hours, the surveyor's hold tally once, and a stevedore
     * figure that counted hold 3 twice — withdrawn before the next report, with the reason on the record.
     *
     * @param  callable(string): SofEventType  $type
     */
    private function dischargeReports(Operation $operation, CarbonImmutable $commenced, CarbonImmutable $now, callable $type): void
    {
        $port = $this->user('port');
        $stopFrom = $commenced->addHours(14);
        $stopTo = $commenced->addHours(20);
        // Cumulative tonnes after $hours, counting no work during the weather stop and rounding as a tally clerk does.
        $at = function (float $hours) use ($commenced, $stopFrom, $stopTo): string {
            $instant = $commenced->addMinutes((int) round($hours * 60));
            $lost = max(0, min($instant->getTimestamp(), $stopTo->getTimestamp()) - $stopFrom->getTimestamp()) / 3600;
            $worked = max(0.0, $hours - $lost);

            return (string) BigDecimal::of((string) ($worked * self::TONNES_PER_HOUR))->dividedBy(10, 0, RoundingMode::Down)->multipliedBy(10)->toScale(3);
        };

        DemoClock::at($stopTo->addMinutes(5), fn () => app(RecordSofEvent::class)($port, $operation, new SofEventData($type('weather_stoppage'), PortSide::Discharge, $stopFrom, $stopTo, DataConfidence::Confirmed,
            remarks: 'Swell in the gulf, grabs stopped by the master.')));

        $record = function (float $hours, DischargeReportSource $source, ?string $remarks = null, ?string $cumulative = null, bool $withPaper = false) use ($operation, $commenced, $at, $port) {
            $reportedAt = $commenced->addMinutes((int) round($hours * 60));
            $cumulative ??= $at($hours);

            return DemoClock::at($reportedAt->addMinutes(12), function () use ($operation, $reportedAt, $cumulative, $source, $remarks, $withPaper, $port) {
                $document = $withPaper ? DemoDocuments::store($port, $operation, DocumentType::DraftSurveyReport, 'discharge-tally-'.$reportedAt->format('Ymd-Hi').'.pdf',
                    'Surveyor\'s discharge tally '.$reportedAt->setTimezone('Europe/Istanbul')->format('d.m.Y H:i'), [
                        'Levant Survey Services - interim discharge tally, MV Euxine Venture, Iskenderun berth 7',
                        'Time: '.$reportedAt->setTimezone('Europe/Istanbul')->format('d.m.Y H:i').' local', '',
                        'Hold 1 discharged to tank top, hold 2 about two thirds, holds 3-5 working.',
                        'Cumulative discharged by hold sounding and grab count: '.number_format((float) $cumulative, 0).' metric tonnes.',
                        '', 'Interim figure only; the outturn is by draft survey on completion.',
                    ]) : null;

                return app(RecordDischargeReport::class)($port, $operation, new DischargeReportData(
                    cumulative: $cumulative, unit: UnitOfMeasure::MetricTonne, reportedAt: $reportedAt, source: $source, sourceDocument: $document, remarks: $remarks,
                ));
            });
        };

        for ($hours = 6; $hours <= self::COMMENCED_HOURS_AGO - 1; $hours += 6) {
            if ($hours === 30) {
                // Six hours before the agent's figure the stevedore sent one of his own — a hold counted twice.
                $wrong = (string) BigDecimal::of($at(27))->plus('1450')->toScale(3);
                $stevedore = $record(27.0, DischargeReportSource::Stevedore, 'Foreman\'s shift report, all hatches.', $wrong);
                DemoClock::at($commenced->addHours(29), fn () => app(VoidDischargeReport::class)($port, $stevedore,
                    'Double-counted hold 3: the night shift\'s grabs were booked again by the day foreman. The agent\'s figure stands.'));
            }
            if ($hours === 42) {
                $record(39.0, DischargeReportSource::Surveyor, 'Surveyor\'s hold tally, witnessed by the receivers.', withPaper: true);
            }
            $record((float) $hours, DischargeReportSource::Agent, $hours === 18 ? 'Weather stop, grabs idle since the last report.' : null);
        }
    }

    /**
     * Freight on the bill of lading and the stevedores at Iskenderun: under FIOS the discharge is ours even though the
     * buyer trucks the coal away. The supplier's FOB loading needs nothing from us; the buyer insures from the rail (CFR).
     */
    private function costs(Operation $operation, CarbonImmutable $loaded, CarbonImmutable $commenced): void
    {
        $finance = $this->user('finance');
        app(SaveCost::class)($finance, $operation, new CostData(
            category: CostCategory::Freight, status: CostStatus::Confirmed, description: 'Voyage charter freight, 33,000 t at 21.75 USD/t',
            amount: '717750.0000', currency: 'USD', incurredOn: $loaded->startOfDay(), counterparty: $this->party('Aurora Maritime'),
            quantity: Quantity::of(self::BL, UnitOfMeasure::MetricTonne), unitRate: '21.7500', unit: UnitOfMeasure::MetricTonne->value,
        ));
        app(SaveCost::class)($finance, $operation, new CostData(
            category: CostCategory::Stevedoring, status: CostStatus::Estimated, description: 'Trimming at Novorossiysk and discharge gangs at Iskenderun, FIOS (charterers\' account), estimate',
            amount: '72600.0000', currency: 'USD', incurredOn: $commenced->startOfDay(), counterparty: $this->party('Körfez Stevedoring'),
        ));
    }

    private function supplier(): Counterparty
    {
        return Counterparty::query()->where('name', 'Azov Black Sea Commodities')->first()
            ?? $this->counterparty('Azov Black Sea Commodities', 'OOO Azov Black Sea Commodities', CounterpartyType::Supplier, 'RU', '2315178946', '1162315053418',
                'export@azov-bsc.example', '+7 8617 55 0147', 'https://azov-bsc.example', 'ul. Sovetov 42, office 610, Novorossiysk 353900, Russia',
                'Irina Volkova', 'Export sales', 'i.volkova@azov-bsc.example', '+7 918 555 0148');
    }

    private function buyer(): Counterparty
    {
        return Counterparty::query()->where('name', 'Hatay Enerji')->first()
            ?? $this->counterparty('Hatay Enerji', 'Hatay Enerji Elektrik Üretim A.Ş.', CounterpartyType::Buyer, 'TR', '4572031869', '0457203186900015',
                'yakit@hatay-enerji.example', '+90 326 555 0190', 'https://hatay-enerji.example', 'Sarıseki Organize Sanayi Bölgesi 2. Cadde No 8, 31200 İskenderun, Hatay',
                'Volkan Tekin', 'Fuel procurement', 'volkan.tekin@hatay-enerji.example', '+90 532 555 0191');
    }

    private function counterparty(string $name, string $legal, CounterpartyType $type, string $country, string $tax, string $registration, string $email, string $phone, string $web, string $address,
        string $contact, string $position, string $contactEmail, string $contactPhone): Counterparty
    {
        $party = app(SaveCounterparty::class)($this->user('owner'), new CounterpartyData(
            name: $name, types: [$type], legalName: $legal, countryCode: $country, taxNumber: $tax, registrationNumber: $registration,
            email: $email, phone: $phone, website: $web, address: $address,
        ));
        app(SaveContact::class)($party, new ContactData(name: $contact, position: $position, email: $contactEmail, phone: $contactPhone, isPrimary: true));
        $this->screened($party->getMorphClass(), $party->id, $legal);

        return $party;
    }

    private function vessel(): Vessel
    {
        $existing = Vessel::query()->where('imo_number', '9487366')->first();
        if ($existing !== null) {
            return $existing;
        }

        // Panama flag: MMSI with the 352 MID, call sign in Panama's 3E series.
        $vessel = app(SaveVessel::class)(new VesselData(
            name: 'MV Euxine Venture', type: VesselType::BulkCarrier, imo: ImoNumber::fromString('9487366'),
            flagCountryCode: 'PA', mmsi: '352004718', callSign: '3EWV6', yearBuilt: 2014,
            deadweight: Quantity::of('57800', UnitOfMeasure::MetricTonne), grossTonnage: 32839,
            notes: 'Supramax, 4 × 36 t cranes with grabs. Regular on the Black Sea – East Mediterranean coal run.',
        ));
        $this->screened($vessel->getMorphClass(), $vessel->id, $vessel->name);

        return $vessel;
    }

    /**
     * Screened against the same list as the rest of the book when first entered: clear.
     */
    private function screened(string $type, int $id, string $name): void
    {
        $screening = new SanctionsScreening;
        $screening->forceFill([
            'company_id' => Company::query()->where('slug', 'atlas-commodities')->sole()->id,
            'subject_type' => $type,
            'subject_id' => $id,
            'screened_name' => $name,
            'provider' => 'file',
            'list_version' => 'b41f7c9a2e05',
            'outcome' => ScreeningOutcome::Clear,
            'match_count' => 0,
            'matches' => null,
            'screened_by_user_id' => $this->user('owner')->id,
            'screened_at' => CarbonImmutable::now('UTC')->subDays(9),
        ])->save();
    }

    /**
     * Alongside the bulk berth north-west of the coal ships, about 800 m from the Aurora.
     */
    private function sighting(Company $atlas, Vessel $vessel, CarbonImmutable $now): void
    {
        $reported = CarbonImmutable::now('UTC')->subMinutes(14);
        $report = new VesselPositionReport;
        $report->forceFill([
            'company_id' => $atlas->id,
            'vessel_id' => $vessel->id,
            'latitude' => 36.5935,
            'longitude' => 36.1660,
            'speed_knots' => 0.0,
            'course_degrees' => 0.0,
            'destination' => 'TRISK',
            'navigational_status' => 'Moored',
            'eta' => null,
            'reported_at' => $reported,
            'fetched_at' => $reported->addMinutes(3),
            'provider' => 'ais',
            'created_at' => $reported,
            'updated_at' => $reported,
        ])->save();
    }

    private function user(string $mailbox): User
    {
        return User::query()->where('email', "{$mailbox}@atlas-commodities.test")->sole();
    }

    private function party(string $name): Counterparty
    {
        return Counterparty::query()->where('name', $name)->sole();
    }
}
