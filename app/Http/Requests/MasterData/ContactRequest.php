<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Domain\Counterparty\DTOs\ContactData;
use App\Models\Counterparty;
use Illuminate\Foundation\Http\FormRequest;

final class ContactRequest extends FormRequest
{
    public function authorize(): bool
    {
        $counterparty = $this->route('counterparty');

        return $counterparty instanceof Counterparty && (bool) $this->user()?->can('update', $counterparty);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'position' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'is_primary' => ['nullable', 'boolean'],
        ];
    }

    public function toData(): ContactData
    {
        return new ContactData(
            name: $this->string('name')->squish()->toString(),
            position: $this->filled('position') ? $this->string('position')->trim()->toString() : null,
            email: $this->filled('email') ? $this->string('email')->trim()->lower()->toString() : null,
            phone: $this->filled('phone') ? $this->string('phone')->trim()->toString() : null,
            isPrimary: $this->boolean('is_primary'),
        );
    }
}
