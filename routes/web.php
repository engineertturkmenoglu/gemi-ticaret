<?php

declare(strict_types=1);

use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Anomalies\AnomalyController;
use App\Http\Controllers\Cases\CaseController;
use App\Http\Controllers\Contracts\ContractController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Documents\DocumentController;
use App\Http\Controllers\Documents\GeneratedDocumentController;
use App\Http\Controllers\Finance\CarrierRateController;
use App\Http\Controllers\Finance\CostController;
use App\Http\Controllers\Finance\ExchangeRateController;
use App\Http\Controllers\Finance\PnlController;
use App\Http\Controllers\Imports\TripImportController;
use App\Http\Controllers\Integrations\ErpExportController;
use App\Http\Controllers\Integrations\InboundMailController;
use App\Http\Controllers\Integrations\SanctionsController;
use App\Http\Controllers\Integrations\VesselPositionController;
use App\Http\Controllers\Intelligence\AiSettingsController;
use App\Http\Controllers\Intelligence\ClaimLetterController;
use App\Http\Controllers\Intelligence\ContractProposalController;
use App\Http\Controllers\Intelligence\ExplanationController;
use App\Http\Controllers\Intelligence\SofProposalController;
use App\Http\Controllers\Invitations\InvitationAcceptanceController;
use App\Http\Controllers\Invoicing\InvoiceController;
use App\Http\Controllers\Laytime\LaytimeController;
use App\Http\Controllers\Localization\GuestLocaleController;
use App\Http\Controllers\Logistics\DriverController;
use App\Http\Controllers\Logistics\TransportAssetController;
use App\Http\Controllers\MasterData\CommodityController;
use App\Http\Controllers\MasterData\CounterpartyContactController;
use App\Http\Controllers\MasterData\CounterpartyController;
use App\Http\Controllers\MasterData\CounterpartyLookupController;
use App\Http\Controllers\MasterData\PortController;
use App\Http\Controllers\MasterData\ToleranceProfileController;
use App\Http\Controllers\MasterData\VesselController;
use App\Http\Controllers\Notifications\NotificationController;
use App\Http\Controllers\Operations\OperationController;
use App\Http\Controllers\Operations\OperationVesselController;
use App\Http\Controllers\Quantities\DischargeReportController;
use App\Http\Controllers\Quantities\VesselFigureController;
use App\Http\Controllers\Reconciliation\ReconciliationController;
use App\Http\Controllers\Reporting\ExecutiveDashboardController;
use App\Http\Controllers\Reporting\LiveBoardController;
use App\Http\Controllers\Reporting\ReportController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\Settings\AuditLogController;
use App\Http\Controllers\Settings\CompanySettingsController;
use App\Http\Controllers\Settings\InvitationController;
use App\Http\Controllers\Settings\MemberController;
use App\Http\Controllers\Settings\RoleController;
use App\Http\Controllers\Settings\SettingsHubController;
use App\Http\Controllers\Sof\SofEventController;
use App\Http\Controllers\Sof\SofEventTypeController;
use App\Http\Controllers\Tenancy\SwitchCompanyController;
use App\Http\Controllers\Trips\CaptureApiController;
use App\Http\Controllers\Trips\TicketPhotoController;
use App\Http\Controllers\Trips\TripController;
use App\Http\Controllers\WelcomeController;
use Illuminate\Support\Facades\Route;

Route::get('/', WelcomeController::class)->name('welcome');

Route::get('/locale/{locale}', GuestLocaleController::class)->name('locale.switch');

// Emailed invitation links: the ULID plus a secret token; throttled against token guessing.
Route::middleware(['throttle:20,1'])->group(function (): void {
    Route::get('/invitations/{invitation}', [InvitationAcceptanceController::class, 'show'])->name('invitations.show');
    Route::post('/invitations/{invitation}/register', [InvitationAcceptanceController::class, 'register'])->middleware('guest')->name('invitations.register');
    Route::post('/invitations/{invitation}/accept', [InvitationAcceptanceController::class, 'accept'])->middleware('auth')->name('invitations.accept');
});

Route::middleware(['auth'])->group(function (): void {
    Route::view('/no-company-access', 'tenancy.no-access')->name('tenancy.no-access');

    Route::middleware(['verified', 'tenant'])->group(function (): void {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::post('/companies/switch', SwitchCompanyController::class)->name('companies.switch');
        Route::get('/settings/profile', ProfileController::class)->name('account.profile');

        Route::post('documents', [DocumentController::class, 'store'])->middleware('throttle:30,1')->name('documents.store');
        Route::get('documents/{document}/download', [DocumentController::class, 'download'])->middleware('throttle:60,1')->name('documents.download');

        // Documents generated from the records on request: never stored, rendered as the figures stand now.
        Route::get('operations/{operation}/close-out.pdf', [GeneratedDocumentController::class, 'closeOut'])->middleware('throttle:20,1')->name('operations.close-out');
        Route::get('operations/{operation}/laytime/statement.pdf', [GeneratedDocumentController::class, 'laytimeStatement'])->middleware('throttle:20,1')->name('operations.laytime.statement');
        Route::get('cases/{case}/pack.pdf', [GeneratedDocumentController::class, 'claimPack'])->middleware('throttle:20,1')->name('cases.pack');
        Route::get('cases/{case}/pack.zip', [GeneratedDocumentController::class, 'claimPackArchive'])->middleware('throttle:10,1')->name('cases.pack.archive');
        Route::delete('documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

        Route::resource('contracts', ContractController::class)->except('destroy');
        Route::post('contracts/{contract}/operations', [ContractController::class, 'link'])->name('contracts.operations.link');
        Route::delete('contracts/{contract}/operations/{operation}', [ContractController::class, 'unlink'])->name('contracts.operations.unlink');

        // Any list a person is looking at can leave as a spreadsheet, with its filters applied.
        Route::get('operations/export.csv', [OperationController::class, 'export'])->middleware('throttle:20,1')->name('operations.export');
        Route::resource('operations', OperationController::class)->except('destroy');
        // A cargo can come off several ships: the vessels of one operation, each with her own parcel.
        Route::post('operations/{operation}/vessels', [OperationVesselController::class, 'store'])->name('operations.vessels.store');
        Route::delete('operations/{operation}/vessels/{parcel}', [OperationVesselController::class, 'destroy'])->name('operations.vessels.destroy');
        Route::get('operations/{operation}/sof', [SofEventController::class, 'index'])->name('operations.sof.index');
        Route::post('operations/{operation}/sof', [SofEventController::class, 'store'])->name('operations.sof.store');
        Route::put('sof-events/{event}', [SofEventController::class, 'update'])->name('sof-events.update');
        Route::delete('sof-events/{event}', [SofEventController::class, 'destroy'])->name('sof-events.destroy');
        Route::get('operations/{operation}/trips', [TripController::class, 'index'])->name('operations.trips.index');
        Route::get('operations/{operation}/trips/export.csv', [TripController::class, 'export'])->middleware('throttle:20,1')->name('operations.trips.export');
        Route::get('operations/{operation}/trips/capture', [TripController::class, 'capture'])->name('operations.trips.capture');
        Route::get('operations/{operation}/trips/offline', [TripController::class, 'offline'])->name('operations.trips.offline');
        Route::prefix('capture-api/operations/{operation}')->name('capture-api.')->middleware('throttle:600,1')->group(function (): void {
            Route::get('bootstrap', [CaptureApiController::class, 'bootstrap'])->name('bootstrap');
            Route::post('loads', [CaptureApiController::class, 'load'])->name('loads');
            Route::post('arrivals', [CaptureApiController::class, 'arrival'])->name('arrivals');
        });
        Route::post('operations/{operation}/trips', [TripController::class, 'storeLoad'])->middleware('throttle:240,1')->name('operations.trips.store');
        Route::post('trips/{leg}/arrival', [TripController::class, 'storeArrival'])->middleware('throttle:240,1')->name('trips.arrival');
        Route::post('trips/{leg}/cancel', [TripController::class, 'cancel'])->name('trips.cancel');
        Route::post('measurements/{measurement}/supersede', [TripController::class, 'supersede'])->name('measurements.supersede');
        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/read', [NotificationController::class, 'markAllRead'])->name('notifications.read');
        Route::get('cases', [CaseController::class, 'index'])->name('cases.index');
        Route::get('cases/create', [CaseController::class, 'create'])->name('cases.create');
        Route::post('cases', [CaseController::class, 'store'])->name('cases.store');
        Route::get('cases/{case}', [CaseController::class, 'show'])->name('cases.show');
        Route::put('cases/{case}', [CaseController::class, 'update'])->name('cases.update');
        Route::post('cases/{case}/transition', [CaseController::class, 'transition'])->name('cases.transition');
        Route::post('cases/{case}/notes', [CaseController::class, 'note'])->name('cases.notes.store');
        Route::post('cases/{case}/letter-draft', [ClaimLetterController::class, 'draft'])->middleware('throttle:10,1')->name('cases.letter.draft');
        Route::post('cases/{case}/letter', [ClaimLetterController::class, 'send'])->name('cases.letter.send');
        Route::post('cases/{case}/recoveries', [CaseController::class, 'recovery'])->name('cases.recoveries.store');
        Route::post('cases/{case}/agreements', [CaseController::class, 'agreement'])->name('cases.agreements.store');
        Route::post('cases/{case}/evidence', [CaseController::class, 'evidence'])->name('cases.evidence.store');
        Route::get('anomalies', [AnomalyController::class, 'index'])->name('anomalies.index');
        Route::get('operations/{operation}/anomalies', [AnomalyController::class, 'forOperation'])->name('operations.anomalies.index');
        Route::post('operations/{operation}/anomalies/detect', [AnomalyController::class, 'detect'])->middleware('throttle:20,1')->name('operations.anomalies.detect');
        Route::post('anomalies/{anomaly}/triage', [AnomalyController::class, 'triage'])->name('anomalies.triage');
        Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
        Route::post('operations/{operation}/invoices', [InvoiceController::class, 'store'])->name('operations.invoices.store');
        Route::post('operations/{operation}/invoices/generate', [InvoiceController::class, 'generate'])->name('operations.invoices.generate');
        Route::post('invoices/{invoice}/lines', [InvoiceController::class, 'storeLine'])->name('invoices.lines.store');
        Route::delete('invoice-lines/{line}', [InvoiceController::class, 'destroyLine'])->name('invoice-lines.destroy');
        Route::post('invoices/{invoice}/transition', [InvoiceController::class, 'transition'])->name('invoices.transition');
        Route::get('operations/{operation}/costs', [CostController::class, 'index'])->name('operations.costs.index');
        Route::post('operations/{operation}/costs', [CostController::class, 'store'])->name('operations.costs.store');
        Route::post('operations/{operation}/costs/sync', [CostController::class, 'sync'])->middleware('throttle:30,1')->name('operations.costs.sync');
        Route::delete('costs/{cost}', [CostController::class, 'destroy'])->name('costs.destroy');
        Route::get('operations/{operation}/pnl', [PnlController::class, 'show'])->name('operations.pnl');
        Route::post('contracts/{contract}/term-proposals', [ContractProposalController::class, 'store'])->middleware('throttle:10,1')->name('contracts.term-proposals.store');
        Route::get('executive', [ExecutiveDashboardController::class, 'show'])->name('executive.show');
        Route::prefix('reports')->name('reports.')->controller(ReportController::class)->group(function (): void {
            Route::get('/', 'index')->name('index');
            Route::get('profitability', 'profitability')->name('profitability');
            Route::get('profitability/export.csv', 'profitabilityExport')->name('profitability.export');
            Route::get('carriers', 'carriers')->name('carriers');
            Route::get('carriers/export.csv', 'carriersExport')->name('carriers.export');
            Route::get('demurrage', 'demurrage')->name('demurrage');
            Route::get('demurrage/export.csv', 'demurrageExport')->name('demurrage.export');
            Route::get('transit-loss', 'transitLoss')->name('transit-loss');
            Route::get('transit-loss/export.csv', 'transitLossExport')->name('transit-loss.export');
        });
        Route::get('live', [LiveBoardController::class, 'show'])->name('live.show');
        Route::post('executive/reading', [ExecutiveDashboardController::class, 'explain'])->middleware('throttle:20,1')->name('executive.reading');
        Route::post('operations/{operation}/sof-proposals', [SofProposalController::class, 'store'])->middleware('throttle:10,1')->name('operations.sof-proposals.store');
        Route::get('sof-proposals/{proposal}', [SofProposalController::class, 'show'])->name('sof-proposals.show');
        Route::post('sof-proposals/{proposal}/apply', [SofProposalController::class, 'apply'])->name('sof-proposals.apply');
        Route::post('sof-proposals/{proposal}/discard', [SofProposalController::class, 'discard'])->name('sof-proposals.discard');
        Route::get('ai-proposals/{proposal}', [ContractProposalController::class, 'show'])->name('ai-proposals.show');
        Route::post('ai-proposal-fields/{field}', [ContractProposalController::class, 'decide'])->name('ai-proposal-fields.decide');
        Route::post('ai-proposals/{proposal}/apply', [ContractProposalController::class, 'apply'])->name('ai-proposals.apply');
        Route::post('ai-proposals/{proposal}/discard', [ContractProposalController::class, 'discard'])->name('ai-proposals.discard');
        Route::get('operations/{operation}/explanation', [ExplanationController::class, 'show'])->name('operations.explanation');
        Route::post('operations/{operation}/explanation', [ExplanationController::class, 'store'])->middleware('throttle:20,1')->name('operations.explanation.store');
        Route::get('operations/{operation}/laytime', [LaytimeController::class, 'show'])->name('operations.laytime.show');
        Route::post('operations/{operation}/laytime', [LaytimeController::class, 'calculate'])->middleware('throttle:30,1')->name('operations.laytime.calculate');
        Route::post('operations/{operation}/laytime/overrides', [LaytimeController::class, 'override'])->name('operations.laytime.overrides.store');
        Route::post('laytime-overrides/{override}/revoke', [LaytimeController::class, 'revoke'])->name('laytime-overrides.revoke');
        Route::get('operations/{operation}/reconciliation', [ReconciliationController::class, 'show'])->name('operations.reconciliation.show');
        Route::post('operations/{operation}/reconciliation', [ReconciliationController::class, 'run'])->middleware('throttle:30,1')->name('operations.reconciliation.run');
        Route::get('operations/{operation}/quantities', [VesselFigureController::class, 'index'])->name('operations.quantities.index');
        Route::post('operations/{operation}/quantities', [VesselFigureController::class, 'store'])->name('operations.quantities.store');
        Route::post('vessel-figures/{measurement}/correct', [VesselFigureController::class, 'correct'])->name('vessel-figures.correct');
        Route::post('operations/{operation}/discharge-reports', [DischargeReportController::class, 'store'])->name('operations.discharge-reports.store');
        Route::post('discharge-reports/{report}/void', [DischargeReportController::class, 'void'])->name('discharge-reports.void');
        Route::get('operations/{operation}/trips/imports', [TripImportController::class, 'create'])->name('operations.trips.imports.create');
        Route::post('operations/{operation}/trips/imports', [TripImportController::class, 'store'])->middleware('throttle:20,1')->name('operations.trips.imports.store');
        Route::get('trip-imports/{batch}', [TripImportController::class, 'show'])->name('trip-imports.show');
        Route::post('trip-imports/{batch}/validate', [TripImportController::class, 'validateMapping'])->middleware('throttle:30,1')->name('trip-imports.validate');
        Route::post('trip-imports/{batch}/commit', [TripImportController::class, 'commit'])->name('trip-imports.commit');
        Route::get('trip-imports/{batch}/errors.csv', [TripImportController::class, 'errors'])->name('trip-imports.errors');
        Route::post('measurements/{measurement}/photos', [TicketPhotoController::class, 'store'])->middleware('throttle:30,1')->name('measurements.photos.store');
        Route::post('operations/{operation}/transition', [OperationController::class, 'transition'])->name('operations.transition');

        Route::get('counterparties/search', [CounterpartyLookupController::class, 'search'])->middleware('throttle:120,1')->name('counterparties.search');
        Route::get('counterparties/export', [CounterpartyLookupController::class, 'export'])->middleware('throttle:10,1')->name('counterparties.export');
        Route::resource('counterparties', CounterpartyController::class)->except('destroy');
        Route::post('counterparties/{counterparty}/archive', [CounterpartyController::class, 'archive'])->name('counterparties.archive');
        Route::post('counterparties/{counterparty}/restore', [CounterpartyController::class, 'restore'])->name('counterparties.restore');
        Route::post('counterparties/{counterparty}/contacts', [CounterpartyContactController::class, 'store'])->name('counterparties.contacts.store');
        Route::put('counterparties/{counterparty}/contacts/{contact}', [CounterpartyContactController::class, 'update'])->name('counterparties.contacts.update');
        Route::prefix('logistics')->name('logistics.')->group(function (): void {
            Route::get('carrier-rates', [CarrierRateController::class, 'index'])->name('carrier-rates.index');
            Route::post('carrier-rates', [CarrierRateController::class, 'store'])->name('carrier-rates.store');
            Route::delete('carrier-rates/{rate}', [CarrierRateController::class, 'destroy'])->name('carrier-rates.destroy');
            Route::resource('assets', TransportAssetController::class)->except(['show', 'destroy']);
            Route::resource('drivers', DriverController::class)->except(['show', 'destroy']);
            Route::post('drivers/{driver}/anonymize', [DriverController::class, 'anonymize'])->name('drivers.anonymize');
        });
        Route::resource('ports', PortController::class)->except('destroy');
        Route::resource('commodities', CommodityController::class)->except('destroy');
        Route::post('commodities/{commodity}/tolerance-profiles', [ToleranceProfileController::class, 'store'])->name('tolerance-profiles.store');
        Route::delete('tolerance-profiles/{profile}', [ToleranceProfileController::class, 'destroy'])->name('tolerance-profiles.destroy');
        Route::resource('vessels', VesselController::class)->except('destroy');
        Route::post('counterparties/{counterparty}/screen', [SanctionsController::class, 'counterparty'])->middleware('throttle:20,1')->name('counterparties.screen');
        Route::post('vessels/{vessel}/screen', [SanctionsController::class, 'vessel'])->middleware('throttle:20,1')->name('vessels.screen');
        Route::get('erp-exports', [ErpExportController::class, 'index'])->name('erp-exports.index');
        Route::post('erp-exports', [ErpExportController::class, 'store'])->middleware('throttle:20,1')->name('erp-exports.store');
        Route::get('erp-exports/{export}/download', [ErpExportController::class, 'download'])->name('erp-exports.download');
        Route::post('erp-exports/{export}/deliver', [ErpExportController::class, 'deliver'])->middleware('throttle:20,1')->name('erp-exports.deliver');
        Route::get('inbound-mail', [InboundMailController::class, 'index'])->name('inbound-mail.index');
        Route::post('inbound-mail/{message}/file', [InboundMailController::class, 'file'])->name('inbound-mail.file');
        Route::post('inbound-mail/{message}/discard', [InboundMailController::class, 'discard'])->name('inbound-mail.discard');
        Route::post('vessels/{vessel}/position', [VesselPositionController::class, 'refresh'])->middleware('throttle:30,1')->name('vessels.position');
        Route::post('sanctions-screenings/{screening}/clear', [SanctionsController::class, 'clear'])->name('sanctions-screenings.clear');
        Route::post('vessels/{vessel}/fetch-particulars', [VesselController::class, 'fetchParticulars'])->middleware('throttle:10,1')->name('vessels.fetch-particulars');
        Route::post('counterparties/{counterparty}/contacts/{contact}/anonymize', [CounterpartyContactController::class, 'anonymize'])->name('counterparties.contacts.anonymize');

        // One box for a plate, a reference, an invoice number or a ship's name.
        Route::get('search', SearchController::class)->middleware('throttle:60,1')->name('search');

        // One door for everything that is configured rather than operated.
        Route::get('settings', SettingsHubController::class)->name('settings.hub');

        Route::prefix('settings')->name('settings.')->group(function (): void {
            Route::get('company', [CompanySettingsController::class, 'edit'])->name('company.edit');
            Route::put('company', [CompanySettingsController::class, 'update'])->name('company.update');
            Route::resource('roles', RoleController::class);
            Route::get('exchange-rates', [ExchangeRateController::class, 'index'])->name('exchange-rates.index');
            Route::post('exchange-rates', [ExchangeRateController::class, 'store'])->name('exchange-rates.store');
            Route::post('exchange-rates/sync', [ExchangeRateController::class, 'sync'])->middleware('throttle:10,1')->name('exchange-rates.sync');
            Route::delete('exchange-rates/{rate}', [ExchangeRateController::class, 'destroy'])->name('exchange-rates.destroy');
            Route::get('ai', [AiSettingsController::class, 'index'])->name('ai.index');
            Route::post('ai/test', [AiSettingsController::class, 'test'])->middleware('throttle:10,1')->name('ai.test');
            Route::get('sof-event-types', [SofEventTypeController::class, 'index'])->name('sof-event-types.index');
            Route::post('sof-event-types', [SofEventTypeController::class, 'store'])->name('sof-event-types.store');
            Route::put('sof-event-types/{type}', [SofEventTypeController::class, 'update'])->name('sof-event-types.update');
            Route::get('members', [MemberController::class, 'index'])->name('members.index');
            Route::get('members/invite', [InvitationController::class, 'create'])->name('invitations.create');
            Route::post('members/invite', [InvitationController::class, 'store'])->middleware('throttle:30,1')->name('invitations.store');
            Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->name('invitations.destroy');
            Route::get('members/{member}', [MemberController::class, 'edit'])->name('members.edit');
            Route::put('members/{member}/roles', [MemberController::class, 'updateRoles'])->name('members.roles.update');
            Route::post('members/{member}/suspend', [MemberController::class, 'suspend'])->name('members.suspend');
            Route::post('members/{member}/reactivate', [MemberController::class, 'reactivate'])->name('members.reactivate');
            Route::get('audit', [AuditLogController::class, 'index'])->name('audit.index');
            Route::post('audit/verify', [AuditLogController::class, 'verify'])->middleware('throttle:6,1')->name('audit.verify');
        });
    });
});

// The mail provider's door: no session, no user, a shared secret and a tight rate limit.
Route::post('webhooks/inbound-mail', [InboundMailController::class, 'webhook'])
    ->middleware('throttle:120,1')->name('webhooks.inbound-mail');
