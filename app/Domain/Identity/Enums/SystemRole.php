<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

use App\Domain\Identity\Enums\Permission as P;

/**
 * Built-in roles shared by all tenants (ADR-008). Their permission sets live here and are synced
 * to the database by `cargoflow:sync-permissions`. Application code must not branch on these.
 */
enum SystemRole: string
{
    case Owner = 'owner';
    case Administrator = 'administrator';
    case OperationsManager = 'operations_manager';
    case CommercialManager = 'commercial_manager';
    case PortOperator = 'port_operator';
    case LogisticsCoordinator = 'logistics_coordinator';
    case FieldOperator = 'field_operator';
    case FinanceManager = 'finance_manager';
    case Executive = 'executive';
    case Auditor = 'auditor';

    public function label(): string
    {
        return __('permissions.roles.'.$this->value.'.name');
    }

    public function description(): string
    {
        return __('permissions.roles.'.$this->value.'.description');
    }

    /**
     * @return list<P>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => P::cases(),
            self::Administrator => P::except(P::IntegrationsManage),
            self::OperationsManager => [
                P::CounterpartiesView, P::VesselsView, P::VesselsManage, P::PortsView, P::PortsManage, P::CargoView, P::CargoManage,
                P::OperationsView, P::OperationsCreate, P::OperationsUpdate, P::OperationsTransition,
                P::ContractsView, P::DocumentsView, P::DocumentsUpload, P::SofView, P::SofManage,
                P::LogisticsView, P::LogisticsManage, P::TripsView, P::TripsCapture, P::TripsManage, P::TripsImport,
                P::ReconciliationView, P::ReconciliationRun, P::ReconciliationTriage, P::CasesView, P::CasesManage,
                P::LaytimeView, P::LaytimeCalculate, P::ClaimsView, P::ReportsView, P::ReportsExport, P::AiUse, P::AiConfirm, P::UsersView,
            ],
            self::CommercialManager => [
                P::CounterpartiesView, P::CounterpartiesManage, P::VesselsView, P::PortsView, P::CargoView, P::CargoManage,
                P::OperationsView, P::OperationsCreate, P::OperationsUpdate, P::ContractsView, P::ContractsManage,
                P::DocumentsView, P::DocumentsUpload, P::SofView, P::ReconciliationView, P::ReconciliationTriage, P::CasesView, P::CasesManage,
                P::LaytimeView, P::LaytimeCalculate, P::LaytimeOverride, P::ClaimsView, P::ClaimsManage, P::FinanceView,
                P::ReportsView, P::ReportsExport, P::AiUse, P::AiConfirm,
            ],
            self::PortOperator => [
                P::VesselsView, P::PortsView, P::CargoView, P::OperationsView, P::OperationsUpdate,
                P::DocumentsView, P::DocumentsUpload, P::SofView, P::SofManage, P::TripsView, P::TripsCapture,
            ],
            self::LogisticsCoordinator => [
                P::CounterpartiesView, P::PortsView, P::CargoView, P::OperationsView, P::DocumentsView, P::DocumentsUpload,
                P::LogisticsView, P::LogisticsManage, P::TripsView, P::TripsCapture, P::TripsManage, P::TripsImport,
                P::ReconciliationView, P::ReconciliationTriage, P::CasesView,
            ],
            self::FieldOperator => [P::OperationsView, P::TripsView, P::TripsCapture, P::DocumentsUpload],
            self::FinanceManager => [
                P::CounterpartiesView, P::OperationsView, P::ContractsView, P::DocumentsView, P::DocumentsUpload,
                P::ReconciliationView, P::CasesView, P::CasesManage, P::LaytimeView, P::ClaimsView, P::ClaimsManage, P::ClaimsSettle,
                P::FinanceView, P::FinanceRatesManage, P::CostsManage, P::InvoicesManage, P::InvoicesApprove, P::ReportsView, P::ReportsExport, P::AiUse,
            ],
            self::Executive => [
                P::OperationsView, P::ReconciliationView, P::CasesView, P::LaytimeView, P::ClaimsView, P::FinanceView,
                P::DashboardExecutive, P::ReportsView, P::ReportsExport, P::AiUse,
            ],
            // readOnly() already contains audit.view.
            self::Auditor => [...P::readOnly(), P::ReportsExport],
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $r): string => $r->value, self::cases());
    }
}
