<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Document\Enums\DocumentType;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoDocuments;
use Illuminate\Database\Seeder;

/**
 * Load-side quantity evidence for MV Aurora and MV Levant Star: the bill of lading, the independent load port draft
 * survey (slightly above the BL, as is common) and the ship's figure — each tied to the paper it was read from.
 */
class DemoQuantitiesSeeder extends Seeder
{
    public function run(RecordVesselFigure $record, TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $operationsManager = User::query()->where('email', 'operations@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($record, $operationsManager): void {
            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
            $surveyor = Counterparty::query()->where('name', 'Levant Survey Services')->sole();
            $blDate = ($aurora->bl_date ?? now()->subDays(12))->toImmutable()->setTime(16, 0);

            $survey = DemoDocuments::store($operationsManager, $aurora, DocumentType::DraftSurveyReport, 'lss-tar-2291-draft-survey.pdf', 'Load port draft survey LSS-TAR-2291', $this->surveyReport('MV Aurora', 'Taranto', 'LSS-TAR-2291', '18,526.400', '9.10', $blDate->subHours(3)));
            $bl = DemoDocuments::store($operationsManager, $aurora, DocumentType::BillOfLading, 'bl-tar-isk-0917.pdf', 'Bill of lading TAR/ISK/0917', $this->billOfLading('MV Aurora', 'TAR/ISK/0917', '18,500', $blDate));

            $record($operationsManager, $aurora, new VesselFigureData(
                kind: VesselFigureKind::LoadDraftSurvey, quantity: '18526.400', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $blDate->subHours(3), confidence: DataConfidence::Surveyor, moisturePct: '9.10',
                surveyor: $surveyor, sourceDocument: $survey, reference: 'LSS-TAR-2291',
            ));
            $record($operationsManager, $aurora, new VesselFigureData(
                kind: VesselFigureKind::BillOfLading, quantity: '18500', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $blDate, confidence: DataConfidence::Confirmed, moisturePct: '9.10', sourceDocument: $bl, reference: 'TAR/ISK/0917',
            ));
            $record($operationsManager, $aurora, new VesselFigureData(
                kind: VesselFigureKind::ShipFigureLoad, quantity: '18478.900', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $blDate->subHours(2), confidence: DataConfidence::Confirmed, notes: 'Vessel experience factor 1.0012 applied by master.',
            ));

            // MV Levant Star: the surveyor found 41 t more than the papers, the ship a little less.
            $levant = Operation::query()->where('title', 'MV Levant Star — steam coal')->sole();
            // Loading finished 70 hours after she arrived at Taranto (see the SOF); the papers were signed four hours later.
            $levantBl = ($levant->eta_discharge ?? CarbonImmutable::now('UTC')->subHours(30))->subDays(8)->addHours(74);
            $levantSurvey = DemoDocuments::store($operationsManager, $levant, DocumentType::DraftSurveyReport, 'lss-tar-2334-draft-survey.pdf', 'Load port draft survey LSS-TAR-2334', $this->surveyReport('MV Levant Star', 'Taranto', 'LSS-TAR-2334', '30,291.150', '8.70', $levantBl->subHours(4)));
            $levantPapers = DemoDocuments::store($operationsManager, $levant, DocumentType::BillOfLading, 'bl-tar-isk-1002.pdf', 'Bill of lading TAR/ISK/1002', $this->billOfLading('MV Levant Star', 'TAR/ISK/1002', '30,250', $levantBl));
            $record($operationsManager, $levant, new VesselFigureData(
                kind: VesselFigureKind::LoadDraftSurvey, quantity: '30291.150', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $levantBl->subHours(4), confidence: DataConfidence::Surveyor, moisturePct: '8.70',
                surveyor: $surveyor, sourceDocument: $levantSurvey, reference: 'LSS-TAR-2334',
            ));
            $record($operationsManager, $levant, new VesselFigureData(
                kind: VesselFigureKind::BillOfLading, quantity: '30250', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $levantBl, confidence: DataConfidence::Confirmed, moisturePct: '8.70', sourceDocument: $levantPapers, reference: 'TAR/ISK/1002',
            ));
            $record($operationsManager, $levant, new VesselFigureData(
                kind: VesselFigureKind::ShipFigureLoad, quantity: '30212.600', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $levantBl->subHours(3), confidence: DataConfidence::Confirmed, notes: 'Ullage of ballast and bunkers by chief officer; VEF 0.9987.',
            ));
        });
    }

    /**
     * @return list<string>
     */
    public static function surveyReport(string $vessel, string $port, string $reference, string $quantity, string $moisture, CarbonImmutable $at): array
    {
        return [
            'Report no.: '.$reference.'      Vessel: '.$vessel.'      Port: '.$port,
            'Survey completed: '.$at->format('d.m.Y H:i').' UTC',
            '',
            'Mean of means draft (corrected)                     see annex A',
            'Displacement corrected for trim, heel and density   see annex A',
            'Deductibles: ballast, fresh water, bunkers, constant as sounded jointly with the chief officer',
            '',
            'Net cargo weight by draft survey: '.$quantity.' metric tonnes',
            'Moisture (ASTM D3302, composite of hatch samples): '.$moisture.' %',
            '',
            'The above figures were obtained by draft survey in accordance with the UN/ECE Code of Uniform Standards and',
            'Procedures for the Performance of Draught Surveys of Coal Cargoes. Accuracy of a draft survey is generally',
            'accepted as +/- 0.5 % of the cargo weight.',
            '',
            'Levant Survey Services - independent surveyors, without prejudice',
        ];
    }

    /**
     * @return list<string>
     */
    public static function billOfLading(string $vessel, string $number, string $quantity, CarbonImmutable $at, string $from = 'Taranto, Italy', string $to = 'Iskenderun, Türkiye', string $cargo = 'Steam coal in bulk'): array
    {
        return [
            'Bill of lading no. '.$number.'          Code name: CONGENBILL, edition 2016',
            'Shipper: Mediterranean Coal Trading S.r.l., Taranto',
            'Consignee: to order of Atlas Commodities',
            'Notify: Iskenderun Steel Works / Hatay Port Agency',
            'Vessel: '.$vessel.'          Port of loading: '.$from.'          Port of discharge: '.$to,
            '',
            'Shipper\'s description of goods: '.$cargo,
            'Gross weight: '.$quantity.' metric tonnes, as per draft survey at the port of loading',
            '',
            'Freight payable as per charter party. Shipped at the port of loading in apparent good order and condition.',
            'Weight, measure, quality, quantity, condition, contents and value unknown.',
            '',
            'Place and date of issue: '.explode(',', $from)[0].', '.$at->format('d.m.Y'),
            'Number of original bills: three (3)',
            '',
            'Signed by the master',
        ];
    }
}
