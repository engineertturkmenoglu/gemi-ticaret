<?php

declare(strict_types=1);

namespace App\Domain\Identity\Services;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Exceptions\PrivilegeEscalationAttempt;
use App\Models\User;

/**
 * Anti-escalation rule for custom roles: an actor may add or remove only permissions they hold
 * in the current company. Permissions already on the role that the actor does not hold are
 * preserved untouched (the actor cannot see or strip them).
 */
final class PermissionGrantPolicy
{
    /**
     * @return list<string>
     */
    public function grantable(User $actor): array
    {
        /** @var list<string> $held */
        $held = $actor->getAllPermissions()->pluck('name')->all();

        return array_values(array_intersect(Permission::values(), $held));
    }

    /**
     * @param  list<string>  $requested
     * @param  list<string>  $existing
     * @return list<string>
     */
    public function ungrantable(User $actor, array $requested, array $existing = []): array
    {
        return array_values(array_diff($requested, $this->grantable($actor), $existing));
    }

    /**
     * @param  list<string>  $requested
     * @param  list<string>  $existing
     * @return list<string> the permission set the role must end up with
     *
     * @throws PrivilegeEscalationAttempt
     */
    public function resolve(User $actor, array $requested, array $existing = []): array
    {
        $unknown = array_diff($requested, Permission::values());
        $ungrantable = $this->ungrantable($actor, $requested, $existing);

        if ($unknown !== [] || $ungrantable !== []) {
            throw PrivilegeEscalationAttempt::for(array_values(array_unique([...$unknown, ...$ungrantable])));
        }

        $grantable = $this->grantable($actor);
        $final = array_unique([
            ...array_intersect($requested, $grantable),
            ...array_diff($existing, $grantable),
        ]);
        sort($final);

        return $final;
    }
}
