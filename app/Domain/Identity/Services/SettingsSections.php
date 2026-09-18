<?php

declare(strict_types=1);

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\ValueObjects\SettingsSection;
use App\Models\User;

/**
 * Everything that is configured rather than operated. It lives behind one door instead of nine
 * entries in the daily navigation: a shipping desk opens these a few times a year, not a few times
 * an hour.
 */
final readonly class SettingsSections
{
    /** Groups on the settings page, in the order they are shown. */
    public const array GROUPS = ['company', 'reference', 'integrations', 'trust'];

    /**
     * @return list<SettingsSection>
     */
    public function all(?User $user): array
    {
        if (! $user instanceof User) {
            return [];
        }

        $sections = [];
        $add = function (string $key, string $group, bool $allowed, string $url) use (&$sections): void {
            if ($allowed) {
                $sections[] = new SettingsSection($key, __('settings.sections.'.$key.'.label'), __('settings.sections.'.$key.'.help'), $url, $group);
            }
        };

        $add('profile', 'company', true, route('account.profile'));
        $add('company', 'company', $user->can(Permission::CompanySettingsManage->value), route('settings.company.edit'));
        $add('members', 'company', $user->can(Permission::UsersView->value), route('settings.members.index'));
        $add('roles', 'company', $user->can(Permission::RolesView->value), route('settings.roles.index'));

        $add('exchange_rates', 'reference', $user->can(Permission::FinanceView->value), route('settings.exchange-rates.index'));
        $add('sof_event_types', 'reference', $user->can(Permission::SofView->value), route('settings.sof-event-types.index'));

        $add('inbound_mail', 'integrations', $user->can(Permission::DocumentsView->value), route('inbound-mail.index'));
        $add('erp_exports', 'integrations', $user->can(Permission::FinanceView->value), route('erp-exports.index'));
        $add('ai', 'integrations', $user->can(Permission::AiUse->value) || $user->can(Permission::CompanySettingsManage->value), route('settings.ai.index'));

        $add('audit', 'trust', $user->can(Permission::AuditView->value), route('settings.audit.index'));

        return $sections;
    }

    public function isVisible(?User $user): bool
    {
        return $this->all($user) !== [];
    }
}
