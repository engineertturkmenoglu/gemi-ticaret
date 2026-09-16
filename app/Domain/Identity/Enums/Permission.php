<?php

declare(strict_types=1);

namespace App\Domain\Identity\Enums;

/**
 * The code-defined permission catalog (`module.action`). Authorization checks use these values,
 * never role names. Permissions for modules of later phases are part of the authorization
 * contract from day one (ADR-016); they gate nothing until their module exists.
 */
enum Permission: string
{
    // Administration
    case CompanySettingsManage = 'company.settings.manage';
    case UsersView = 'users.view';
    case UsersInvite = 'users.invite';
    case UsersManage = 'users.manage';
    case RolesView = 'roles.view';
    case RolesManage = 'roles.manage';
    case AuditView = 'audit.view';

    // Master data
    case CounterpartiesView = 'counterparties.view';
    case CounterpartiesManage = 'counterparties.manage';
    case VesselsView = 'vessels.view';
    case VesselsManage = 'vessels.manage';
    case PortsView = 'ports.view';
    case PortsManage = 'ports.manage';
    case CargoView = 'cargo.view';
    case CargoManage = 'cargo.manage';

    // Operations
    case OperationsView = 'operations.view';
    case OperationsCreate = 'operations.create';
    case OperationsUpdate = 'operations.update';
    case OperationsTransition = 'operations.transition';
    case ContractsView = 'contracts.view';
    case ContractsManage = 'contracts.manage';
    case DocumentsView = 'documents.view';
    case DocumentsUpload = 'documents.upload';
    case DocumentsDelete = 'documents.delete';
    case SofView = 'sof.view';
    case SofManage = 'sof.manage';

    // Logistics
    case LogisticsView = 'logistics.view';
    case LogisticsManage = 'logistics.manage';
    case TripsView = 'trips.view';
    case TripsCapture = 'trips.capture';
    case TripsManage = 'trips.manage';
    case TripsImport = 'trips.import';

    // Reconciliation & claims
    case ReconciliationView = 'reconciliation.view';
    case ReconciliationRun = 'reconciliation.run';
    case ReconciliationOverride = 'reconciliation.override';
    case ReconciliationTriage = 'reconciliation.triage';
    case CasesView = 'cases.view';
    case CasesManage = 'cases.manage';
    case LaytimeView = 'laytime.view';
    case LaytimeCalculate = 'laytime.calculate';
    case LaytimeOverride = 'laytime.override';
    case ClaimsView = 'claims.view';
    case ClaimsManage = 'claims.manage';
    case ClaimsSettle = 'claims.settle';

    // Finance
    case FinanceView = 'finance.view';
    case FinanceRatesManage = 'finance.rates_manage';
    case CostsManage = 'costs.manage';
    case InvoicesManage = 'invoices.manage';
    case InvoicesApprove = 'invoices.approve';

    // Insight
    case DashboardExecutive = 'dashboard.executive';
    case ReportsView = 'reports.view';
    case ReportsExport = 'reports.export';
    case AiUse = 'ai.use';
    case AiConfirm = 'ai.confirm';
    case IntegrationsManage = 'integrations.manage';

    public function module(): string
    {
        return explode('.', $this->value)[0];
    }

    public function moduleLabel(): string
    {
        return __('permissions.modules.'.$this->module());
    }

    public function label(): string
    {
        return __('permissions.permissions.'.str_replace('.', '_', $this->value));
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $p): string => $p->value, self::cases());
    }

    /**
     * Holding all of these means someone can still administer the company. At least one active
     * member must always hold them (MembershipAuthority::assertAdministrationRetained).
     *
     * @return list<self>
     */
    public static function administration(): array
    {
        return [self::UsersManage, self::RolesManage, self::CompanySettingsManage];
    }

    /**
     * @return list<self>
     */
    public static function except(self ...$excluded): array
    {
        $permissions = [];

        foreach (self::cases() as $permission) {
            if (! in_array($permission, $excluded, true)) {
                $permissions[] = $permission;
            }
        }

        return $permissions;
    }

    /**
     * Catalog grouped by module, in declaration order.
     *
     * @return array<string, list<self>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::cases() as $permission) {
            $groups[$permission->module()][] = $permission;
        }

        return $groups;
    }

    /**
     * @return list<self>
     */
    public static function readOnly(): array
    {
        return array_values(array_filter(
            self::cases(),
            static fn (self $p): bool => str_ends_with($p->value, '.view') || $p === self::DashboardExecutive || $p === self::ReportsView,
        ));
    }
}
