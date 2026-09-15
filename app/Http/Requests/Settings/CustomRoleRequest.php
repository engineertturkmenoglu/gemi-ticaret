<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Domain\Identity\DTOs\CustomRoleData;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Services\PermissionGrantPolicy;
use App\Domain\Identity\Services\ReservedRoleNames;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CustomRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $role = $this->route('role');

        return $role instanceof Role
            ? (bool) $this->user()?->can('update', $role)
            : (bool) $this->user()?->can('create', Role::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(TenantContext $tenant, ReservedRoleNames $reserved, PermissionGrantPolicy $grants): array
    {
        $role = $this->route('role');
        /** @var User $user */
        $user = $this->user();
        /** @var list<string> $existing */
        $existing = $role instanceof Role ? $role->permissions()->pluck('name')->all() : [];

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('roles', 'name')
                    ->where('company_id', $tenant->requireCompanyId(Role::class))
                    ->ignore($role instanceof Role ? $role->id : null),
                function (string $attribute, mixed $value, Closure $fail) use ($reserved): void {
                    if (is_string($value) && $reserved->isReserved($value)) {
                        $fail(__('roles.validation.reserved_name'));
                    }
                },
            ],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => [
                'present', 'array',
                function (string $attribute, mixed $value, Closure $fail) use ($grants, $user, $existing): void {
                    /** @var list<string> $requested */
                    $requested = is_array($value) ? array_values(array_filter($value, 'is_string')) : [];

                    if ($grants->ungrantable($user, $requested, $existing) !== []) {
                        $fail(__('roles.validation.escalation'));
                    }
                },
            ],
            'permissions.*' => ['string', 'distinct', Rule::in(Permission::values())],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['permissions' => $this->input('permissions', [])]);
    }

    public function toData(): CustomRoleData
    {
        /** @var list<string> $permissions */
        $permissions = array_values((array) $this->validated('permissions'));

        return new CustomRoleData(
            name: $this->string('name')->squish()->toString(),
            description: $this->filled('description') ? $this->string('description')->trim()->toString() : null,
            permissions: $permissions,
        );
    }
}
