<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Anomaly\Services\AnomalyDetectionTrigger;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Integrations\Contracts\ExchangeRateFeed;
use App\Domain\Integrations\Contracts\SanctionsList;
use App\Domain\Integrations\Contracts\VesselPositionProvider;
use App\Domain\Integrations\Providers\FileSanctionsList;
use App\Domain\Integrations\Providers\HttpVesselPositionProvider;
use App\Domain\Integrations\Providers\NullExchangeRateFeed;
use App\Domain\Integrations\Providers\NullSanctionsList;
use App\Domain\Integrations\Providers\NullVesselPositionProvider;
use App\Domain\Integrations\Providers\TcmbExchangeRateFeed;
use App\Domain\Integrations\Services\NameMatcher;
use App\Domain\Intelligence\Contracts\AiProvider;
use App\Domain\Intelligence\Providers\ClaudeProvider;
use App\Domain\Intelligence\Providers\NullAiProvider;
use App\Domain\Reconciliation\Services\ReconciliationEngine;
use App\Domain\Reconciliation\Strategies\BulkWeight\BulkWeightReconciliation;
use App\Domain\Reconciliation\Strategies\UnitCount\UnitCountReconciliation;
use App\Domain\Vessel\Contracts\VesselDataProviderInterface;
use App\Domain\Vessel\Providers\NullVesselDataProvider;
use App\Listeners\RecordAuthenticationEvents;
use App\Models\AiInteraction;
use App\Models\AiInterpretation;
use App\Models\AiProposal;
use App\Models\AiProposalField;
use App\Models\Anomaly;
use App\Models\AuditLog;
use App\Models\CarrierRate;
use App\Models\CaseFile;
use App\Models\CaseNote;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMembership;
use App\Models\Contract;
use App\Models\Cost;
use App\Models\Counterparty;
use App\Models\CounterpartyContact;
use App\Models\CurrencyRate;
use App\Models\DischargeReport;
use App\Models\Document;
use App\Models\Driver;
use App\Models\ErpExport;
use App\Models\ImportBatch;
use App\Models\InboundAttachment;
use App\Models\InboundMessage;
use App\Models\IntegrationCall;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\LaytimeCalculation;
use App\Models\LaytimeOverride;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\OperationVessel;
use App\Models\PhotoEvidence;
use App\Models\Port;
use App\Models\ReconciliationRun;
use App\Models\Role;
use App\Models\SanctionsScreening;
use App\Models\SofEvent;
use App\Models\SofEventType;
use App\Models\ToleranceProfile;
use App\Models\TransportAsset;
use App\Models\TransportLeg;
use App\Models\User;
use App\Models\Vessel;
use App\Models\VesselPositionReport;
use App\View\Composers\AppLayoutComposer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Integrations degrade gracefully: the null provider is bound unless one is configured (docs/architecture.md §7).
        // Reconciliation strategies are added to this tag as they are implemented (Phase 2/4).
        $this->app->tag([BulkWeightReconciliation::class, UnitCountReconciliation::class], 'reconciliation.strategies');
        $this->app->singleton(ReconciliationEngine::class, fn ($app) => new ReconciliationEngine($app->tagged('reconciliation.strategies')));

        $this->app->bind(VesselDataProviderInterface::class, fn ($app) => $app->make((string) config('cargoflow.integrations.vessel_data', NullVesselDataProvider::class)));

        // AI is a provider behind an interface: no key (or the switch off) means the null provider,
        // and every feature has to cope with that.
        $this->app->bind(VesselPositionProvider::class, function ($app): VesselPositionProvider {
            $url = (string) config('cargoflow.integrations.position_url', '');
            if (trim($url) === '') {
                return new NullVesselPositionProvider;
            }

            return new HttpVesselPositionProvider(
                $app->make(Http::class), $url,
                array_filter((array) config('cargoflow.integrations.position_fields', [])),
                array_filter((array) config('cargoflow.integrations.position_headers', [])),
            );
        });

        $this->app->bind(SanctionsList::class, function ($app): SanctionsList {
            $path = (string) config('cargoflow.integrations.sanctions_list', '');

            return trim($path) === '' ? new NullSanctionsList : new FileSanctionsList($app->make(NameMatcher::class), $path);
        });

        $this->app->bind(ExchangeRateFeed::class, function ($app): ExchangeRateFeed {
            return match ((string) config('cargoflow.integrations.exchange_rates', 'none')) {
                'tcmb' => new TcmbExchangeRateFeed($app->make(Http::class), (string) config('cargoflow.integrations.tcmb_base_url')),
                default => new NullExchangeRateFeed,
            };
        });

        $this->app->singleton(AiProvider::class, function ($app): AiProvider {
            $key = (string) config('cargoflow.ai.api_key', '');
            if (! (bool) config('cargoflow.ai.enabled', false) || config('cargoflow.ai.provider') !== 'claude' || trim($key) === '') {
                return new NullAiProvider;
            }

            return new ClaudeProvider(
                $app->make(Http::class), $key, (string) config('cargoflow.ai.model', ''),
                (string) config('cargoflow.ai.base_url'), (string) config('cargoflow.ai.api_version'),
                (int) config('cargoflow.ai.timeout', 60), (int) config('cargoflow.ai.attempts', 2),
            );
        });
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);

        // Evidence changed → re-detect the operation's anomalies (queued, unique per operation).
        TransportLeg::saved(fn (TransportLeg $leg) => AnomalyDetectionTrigger::operationChanged($leg->operation_id));
        MeasurementEvent::saved(fn (MeasurementEvent $measurement) => AnomalyDetectionTrigger::operationChanged($measurement->operation_id));
        PhotoEvidence::created(fn (PhotoEvidence $evidence) => AnomalyDetectionTrigger::operationChanged($evidence->measurement()->value('operation_id')));
        CaseFile::saved(fn (CaseFile $case) => AnomalyDetectionTrigger::operationChanged($case->operation_id));
        Invoice::saved(fn (Invoice $invoice) => AnomalyDetectionTrigger::operationChanged($invoice->operation_id));
        Operation::updated(fn (Operation $operation) => $operation->wasChanged('status') ? AnomalyDetectionTrigger::operationChanged($operation->id) : null);

        // Stable polymorphic names: audit rows (hashed) and role assignments must survive class renames.
        // The executive dashboard is a permission, not a role: whoever holds it sees the portfolio.
        Gate::define('viewExecutiveDashboard', fn (User $user): bool => $user->can(Permission::DashboardExecutive->value));
        // Analysis reports likewise: reading them and taking their tables away are two permissions.
        Gate::define('viewReports', fn (User $user): bool => $user->can(Permission::ReportsView->value));
        Gate::define('exportReports', fn (User $user): bool => $user->can(Permission::ReportsView->value) && $user->can(Permission::ReportsExport->value));

        Relation::enforceMorphMap([
            'user' => User::class,
            'company' => Company::class,
            'company_membership' => CompanyMembership::class,
            'company_invitation' => CompanyInvitation::class,
            'role' => Role::class,
            'counterparty' => Counterparty::class,
            'counterparty_contact' => CounterpartyContact::class,
            'port' => Port::class,
            'vessel' => Vessel::class,
            'commodity' => Commodity::class,
            'tolerance_profile' => ToleranceProfile::class,
            'operation' => Operation::class,
            'operation_vessel' => OperationVessel::class,
            'discharge_report' => DischargeReport::class,
            'document' => Document::class,
            'contract' => Contract::class,
            'sof_event' => SofEvent::class,
            'sof_event_type' => SofEventType::class,
            'transport_asset' => TransportAsset::class,
            'driver' => Driver::class,
            'transport_leg' => TransportLeg::class,
            'measurement_event' => MeasurementEvent::class,
            'photo_evidence' => PhotoEvidence::class,
            'import_batch' => ImportBatch::class,
            'reconciliation_run' => ReconciliationRun::class,
            'anomaly' => Anomaly::class,
            'exchange_rate' => CurrencyRate::class,
            'carrier_rate' => CarrierRate::class,
            'cost' => Cost::class,
            'invoice' => Invoice::class,
            'invoice_line' => InvoiceLine::class,
            'case_file' => CaseFile::class,
            'case_note' => CaseNote::class,
            'laytime_calculation' => LaytimeCalculation::class,
            'laytime_override' => LaytimeOverride::class,
            'ai_interaction' => AiInteraction::class,
            'integration_call' => IntegrationCall::class,
            'sanctions_screening' => SanctionsScreening::class,
            'vessel_position' => VesselPositionReport::class,
            'erp_export' => ErpExport::class,
            'inbound_message' => InboundMessage::class,
            'inbound_attachment' => InboundAttachment::class,
            'ai_interpretation' => AiInterpretation::class,
            'ai_proposal' => AiProposal::class,
            'ai_proposal_field' => AiProposalField::class,
            'audit_log' => AuditLog::class,
        ]);

        // No lazy loading (N+1), no silently discarded attributes, no missing attributes outside production.
        Model::shouldBeStrict(! $this->app->isProduction());
        DB::prohibitDestructiveCommands($this->app->isProduction());

        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(12)->mixedCase()->numbers()->uncompromised()
            : Password::min(8));

        Event::subscribe(RecordAuthenticationEvents::class);

        View::composer('components.layouts.app', AppLayoutComposer::class);
    }
}
