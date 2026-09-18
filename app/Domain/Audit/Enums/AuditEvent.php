<?php

declare(strict_types=1);

namespace App\Domain\Audit\Enums;

enum AuditEvent: string
{
    case ModelCreated = 'model.created';
    case ModelUpdated = 'model.updated';
    case ModelDeleted = 'model.deleted';

    case AuthLogin = 'auth.login';
    case AuthLogout = 'auth.logout';
    case AuthLoginFailed = 'auth.login_failed';
    case AuthLockout = 'auth.lockout';
    case AuthPasswordReset = 'auth.password_reset';
    case AuthPasswordChanged = 'auth.password_changed';
    case AuthEmailVerified = 'auth.email_verified';
    case AuthTwoFactorEnabled = 'auth.two_factor_enabled';
    case AuthTwoFactorDisabled = 'auth.two_factor_disabled';
    case AuthRecoveryCodesRegenerated = 'auth.recovery_codes_regenerated';

    case CompanyRegistered = 'company.registered';
    case CompanySettingsUpdated = 'company.settings_updated';
    case CompanySwitched = 'tenancy.company_switched';

    case RoleCreated = 'role.created';
    case RoleUpdated = 'role.updated';
    case RoleDeleted = 'role.deleted';

    case ProfileUpdated = 'user.profile_updated';

    case MemberInvited = 'member.invited';
    case InvitationRevoked = 'member.invitation_revoked';
    case InvitationAccepted = 'member.invitation_accepted';
    case MemberRolesChanged = 'member.roles_changed';
    case MemberSuspended = 'member.suspended';
    case MemberReactivated = 'member.reactivated';

    case OperationStatusChanged = 'operation.status_changed';

    case DocumentDownloaded = 'document.downloaded';
    case DocumentIntegrityFailed = 'document.integrity_failed';

    case ContractLinked = 'contract.operation_linked';
    case ContractUnlinked = 'contract.operation_unlinked';

    case SofEventRevised = 'sof.event_revised';
    case SofEventRemoved = 'sof.event_removed';

    case MeasurementSuperseded = 'measurement.superseded';
    case TransportLegCancelled = 'transport_leg.cancelled';

    case ImportQueued = 'import.queued';
    case ImportCompleted = 'import.completed';

    case ReconciliationRun = 'reconciliation.run';
    case AnomalyTriaged = 'anomaly.triaged';

    case CaseStatusChanged = 'case.status_changed';
    case CaseRecoveryRecorded = 'case.recovery_recorded';
    case CaseAgreementRecorded = 'case.agreement_recorded';

    case LaytimeCalculated = 'laytime.calculated';
    case LaytimeOverrideAdded = 'laytime.override_added';
    case LaytimeOverrideRevoked = 'laytime.override_revoked';

    case InvoiceStatusChanged = 'invoice.status_changed';

    case AiProposalCreated = 'ai.proposal_created';
    case AiFieldAccepted = 'ai.field_accepted';
    case AiFieldRejected = 'ai.field_rejected';
    case AiProposalApplied = 'ai.proposal_applied';
    case AiProposalDiscarded = 'ai.proposal_discarded';

    case SanctionsHitCleared = 'sanctions.hit_cleared';

    public function label(): string
    {
        // Translation keys cannot contain dots (they would be read as nesting).
        return __('audit.events.'.str_replace('.', '_', $this->value));
    }
}
