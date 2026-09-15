<?php

declare(strict_types=1);

namespace App\Domain\Membership\Exceptions;

use RuntimeException;

/**
 * A membership change that is authorized in principle but breaks a company rule. The message key
 * is a translation key shown to the user.
 */
final class MembershipRuleViolation extends RuntimeException
{
    private function __construct(public readonly string $translationKey)
    {
        parent::__construct($translationKey);
    }

    public static function administrationWouldBeLost(): self
    {
        return new self('members.errors.administration_retained');
    }

    public static function memberOutranksActor(): self
    {
        return new self('members.errors.outranks_you');
    }

    public static function cannotSuspendYourself(): self
    {
        return new self('members.errors.cannot_suspend_self');
    }

    public static function roleNotGrantable(): self
    {
        return new self('members.errors.role_not_grantable');
    }

    public static function alreadyMember(): self
    {
        return new self('members.errors.already_member');
    }

    public static function invitationUnusable(): self
    {
        return new self('members.errors.invitation_unusable');
    }

    public static function invitationForAnotherEmail(): self
    {
        return new self('members.errors.invitation_other_email');
    }
}
