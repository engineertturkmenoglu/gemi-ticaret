<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Audit\Services\UserEventCompany;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

final class UpdateUserPassword implements UpdatesUserPasswords
{
    use PasswordValidationRules;

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly UserEventCompany $eventCompany,
        private readonly ConnectionInterface $db,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, array $input): void
    {
        Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => $this->passwordRules(),
        ])->validateWithBag('updatePassword');

        $this->db->transaction(function () use ($user, $input): void {
            $user->forceFill(['password' => Hash::make((string) $input['password'])])->save();

            $this->audit->record(AuditEvent::AuthPasswordChanged, $user, company: $this->eventCompany->for($user), actor: $user);
        });
    }
}
