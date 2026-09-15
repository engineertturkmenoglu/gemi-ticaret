<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Audit\Services\UserEventCompany;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Str;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;

final readonly class RecordAuthenticationEvents
{
    public function __construct(
        private AuditLogger $audit,
        private UserEventCompany $eventCompany,
    ) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(Login::class, fn (Login $e) => $this->forUser(AuditEvent::AuthLogin, $e->user));
        $events->listen(Logout::class, fn (Logout $e) => $this->forUser(AuditEvent::AuthLogout, $e->user));
        $events->listen(PasswordReset::class, fn (PasswordReset $e) => $this->forUser(AuditEvent::AuthPasswordReset, $e->user));
        $events->listen(Verified::class, fn (Verified $e) => $this->forUser(AuditEvent::AuthEmailVerified, $e->user));
        $events->listen(TwoFactorAuthenticationConfirmed::class, fn (TwoFactorAuthenticationConfirmed $e) => $this->forUser(AuditEvent::AuthTwoFactorEnabled, $e->user));
        $events->listen(TwoFactorAuthenticationDisabled::class, fn (TwoFactorAuthenticationDisabled $e) => $this->forUser(AuditEvent::AuthTwoFactorDisabled, $e->user));
        $events->listen(RecoveryCodesGenerated::class, fn (RecoveryCodesGenerated $e) => $this->forUser(AuditEvent::AuthRecoveryCodesRegenerated, $e->user));

        $events->listen(Failed::class, function (Failed $e): void {
            $email = $e->credentials['email'] ?? null;
            $metadata = ['email' => is_string($email) ? Str::lower($email) : null];

            $e->user instanceof User
                ? $this->forUser(AuditEvent::AuthLoginFailed, $e->user, $metadata, actor: false)
                : $this->audit->record(AuditEvent::AuthLoginFailed, metadata: $metadata);
        });

        $events->listen(Lockout::class, function (Lockout $e): void {
            $this->audit->record(AuditEvent::AuthLockout, metadata: ['email' => Str::lower((string) $e->request->input('email'))]);
        });
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function forUser(AuditEvent $event, mixed $user, array $metadata = [], bool $actor = true): void
    {
        if (! $user instanceof User) {
            if (! $user instanceof Authenticatable) {
                $this->audit->record($event, metadata: $metadata);
            }

            return;
        }

        $this->audit->record(
            $event,
            $user,
            metadata: $metadata,
            company: $this->eventCompany->for($user),
            actor: $actor ? $user : null,
        );
    }
}
