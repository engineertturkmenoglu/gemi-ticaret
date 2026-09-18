<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Localization\Services\SupportedLocales;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

final readonly class AppLayoutComposer
{
    public function __construct(
        private Request $request,
        private TenantContext $tenant,
        private SupportedLocales $locales,
    ) {}

    public function compose(View $view): void
    {
        $user = $this->request->user();

        $view->with([
            'layoutUser' => $user,
            'currentCompany' => $this->tenant->company(),
            'unreadNotifications' => $user instanceof User && $this->tenant->hasCompany()
                ? $user->unreadNotifications()->where('company_id', $this->tenant->companyId())->count()
                : 0,
            'switchableCompanies' => $user instanceof User
                ? $user->accessibleCompanies()->orderBy('companies.name')->get(['companies.id', 'companies.ulid', 'companies.name'])
                : collect(),
            'textDirection' => $this->locales->direction(app()->getLocale()),
            'mainNav' => [
                ['route' => 'dashboard', 'label' => __('ui.nav.dashboard'), 'active' => $this->request->routeIs('dashboard'), 'visible' => true],
                ['route' => 'operations.index', 'label' => __('ui.nav.operations'), 'active' => $this->request->routeIs('operations.*') && ! $this->request->routeIs('operations.anomalies.*'), 'visible' => $user instanceof User && $this->tenant->hasCompany() && $user->can(Permission::OperationsView->value)],
                ['route' => 'executive.show', 'label' => __('ui.nav.executive'), 'active' => $this->request->routeIs('executive.*'), 'visible' => $user instanceof User && $this->tenant->hasCompany() && $user->can(Permission::DashboardExecutive->value)],
                ['route' => 'anomalies.index', 'label' => __('ui.nav.anomalies'), 'active' => $this->request->routeIs('anomalies.*', 'operations.anomalies.*'), 'visible' => $user instanceof User && $this->tenant->hasCompany() && $user->can(Permission::ReconciliationView->value)],
                ['route' => 'invoices.index', 'label' => __('ui.nav.invoices'), 'active' => $this->request->routeIs('invoices.*'), 'visible' => $user instanceof User && $this->tenant->hasCompany() && $user->can(Permission::FinanceView->value)],
                ['route' => 'cases.index', 'label' => __('ui.nav.cases'), 'active' => $this->request->routeIs('cases.*'), 'visible' => $user instanceof User && $this->tenant->hasCompany() && $user->can(Permission::CasesView->value)],
                ['route' => 'contracts.index', 'label' => __('ui.nav.contracts'), 'active' => $this->request->routeIs('contracts.*'), 'visible' => $user instanceof User && $this->tenant->hasCompany() && $user->can(Permission::ContractsView->value)],
                ['route' => 'logistics.assets.index', 'label' => __('ui.nav.logistics'), 'active' => $this->request->routeIs('logistics.*'), 'visible' => $user instanceof User && $this->tenant->hasCompany() && $user->can(Permission::LogisticsView->value)],
                ['route' => 'counterparties.index', 'label' => __('ui.nav.counterparties'), 'active' => $this->request->routeIs('counterparties.*'), 'visible' => $user instanceof User && $this->tenant->hasCompany() && $user->can(Permission::CounterpartiesView->value)],
                ['route' => 'commodities.index', 'label' => __('ui.nav.commodities'), 'active' => $this->request->routeIs('commodities.*'), 'visible' => $user instanceof User && $this->tenant->hasCompany() && $user->can(Permission::CargoView->value)],
                ['route' => 'vessels.index', 'label' => __('ui.nav.vessels'), 'active' => $this->request->routeIs('vessels.*'), 'visible' => $user instanceof User && $this->tenant->hasCompany() && $user->can(Permission::VesselsView->value)],
                ['route' => 'ports.index', 'label' => __('ui.nav.ports'), 'active' => $this->request->routeIs('ports.*'), 'visible' => $user instanceof User && $this->tenant->hasCompany() && $user->can(Permission::PortsView->value)],
            ],
            'settingsNav' => $user instanceof User && $this->tenant->hasCompany() ? [
                ['route' => 'settings.company.edit', 'label' => __('ui.nav.company'), 'active' => $this->request->routeIs('settings.company.*'), 'visible' => $user->can(Permission::CompanySettingsManage->value)],
                ['route' => 'settings.members.index', 'label' => __('ui.nav.members'), 'active' => $this->request->routeIs('settings.members.*', 'settings.invitations.*'), 'visible' => $user->can(Permission::UsersView->value)],
                ['route' => 'settings.roles.index', 'label' => __('ui.nav.roles'), 'active' => $this->request->routeIs('settings.roles.*'), 'visible' => $user->can(Permission::RolesView->value)],
                ['route' => 'settings.exchange-rates.index', 'label' => __('ui.nav.exchange_rates'), 'active' => $this->request->routeIs('settings.exchange-rates.*'), 'visible' => $user->can(Permission::FinanceView->value)],
                ['route' => 'settings.sof-event-types.index', 'label' => __('ui.nav.sof_event_types'), 'active' => $this->request->routeIs('settings.sof-event-types.*'), 'visible' => $user->can(Permission::SofView->value)],
                ['route' => 'erp-exports.index', 'label' => __('ui.nav.erp_exports'), 'active' => $this->request->routeIs('erp-exports.*'), 'visible' => $user->can(Permission::FinanceView->value)],
                ['route' => 'inbound-mail.index', 'label' => __('ui.nav.inbound_mail'), 'active' => $this->request->routeIs('inbound-mail.*'), 'visible' => $user->can(Permission::DocumentsView->value)],
                ['route' => 'settings.ai.index', 'label' => __('ui.nav.ai'), 'active' => $this->request->routeIs('settings.ai.*'), 'visible' => $user->can(Permission::AiUse->value) || $user->can(Permission::CompanySettingsManage->value)],
                ['route' => 'settings.audit.index', 'label' => __('ui.nav.audit'), 'active' => $this->request->routeIs('settings.audit.*'), 'visible' => $user->can(Permission::AuditView->value)],
            ] : [],
        ]);
    }
}
