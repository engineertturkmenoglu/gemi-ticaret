<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Audit\Services\UserEventCompany;
use App\Domain\Localization\Services\SupportedLocales;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

final readonly class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    public function __construct(
        private SupportedLocales $locales,
        private AuditLogger $audit,
        private UserEventCompany $eventCompany,
        private ConnectionInterface $db,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, array $input): void
    {
        /** @var array{name: string, email: string, locale?: string|null, timezone?: string|null} $validated */
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'locale' => ['nullable', 'string', Rule::in($this->locales->codes())],
            'timezone' => ['nullable', 'string', 'timezone:all'],
        ])->validateWithBag('updateProfileInformation');

        $emailChanged = Str::lower($validated['email']) !== $user->email;

        $this->db->transaction(function () use ($user, $validated, $emailChanged): void {
            $user->forceFill([
                'name' => $validated['name'],
                'email' => Str::lower($validated['email']),
                'locale' => $validated['locale'] ?? null,
                'timezone' => $validated['timezone'] ?? null,
            ]);

            if ($emailChanged) {
                $user->forceFill(['email_verified_at' => null]);
            }

            $changes = $user->getDirty();
            $old = array_intersect_key($user->getOriginal(), $changes);
            $user->save();

            if ($changes !== []) {
                $this->audit->record(AuditEvent::ProfileUpdated, $user, $old, $changes, company: $this->eventCompany->for($user), actor: $user);
            }
        });

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }
    }
}
