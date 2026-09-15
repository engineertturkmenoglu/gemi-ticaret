<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Models\CompanyMembership;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateMemberRolesRequest extends FormRequest
{
    public function authorize(): bool
    {
        $member = $this->route('member');

        return $member instanceof CompanyMembership && (bool) $this->user()?->can('update', $member);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['string', 'ulid', 'distinct'],
        ];
    }

    /**
     * @return list<string>
     */
    public function roleUlids(): array
    {
        return array_values(array_map('strval', (array) $this->validated('roles')));
    }
}
