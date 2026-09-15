<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Domain\Counterparty\DTOs\CounterpartyData;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Models\Counterparty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\Intl\Countries;

final class CounterpartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        $counterparty = $this->route('counterparty');

        return $counterparty instanceof Counterparty
            ? (bool) $this->user()?->can('update', $counterparty)
            : (bool) $this->user()?->can('create', Counterparty::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $counterparty = $this->route('counterparty');

        return [
            // Uniqueness is checked through the tenant-scoped model, so other companies' names never collide.
            'name' => ['required', 'string', 'max:150', function (string $attribute, mixed $value, \Closure $fail) use ($counterparty): void {
                $exists = Counterparty::query()
                    ->where('name', is_string($value) ? trim($value) : '')
                    ->when($counterparty instanceof Counterparty ? $counterparty->id : null, fn ($q, int $id) => $q->whereKeyNot($id))
                    ->exists();

                if ($exists) {
                    $fail(__('validation.unique', ['attribute' => __('counterparties.fields.name')]));
                }
            }],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['string', 'distinct', Rule::enum(CounterpartyType::class)],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'country_code' => ['nullable', 'string', Rule::in(Countries::getCountryCodes())],
            'tax_number' => ['nullable', 'string', 'max:50'],
            'registration_number' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'website' => ['nullable', 'url:http,https', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function toData(): CounterpartyData
    {
        $optional = fn (string $key): ?string => $this->filled($key) ? trim((string) $this->input($key)) : null;

        return new CounterpartyData(
            name: $this->string('name')->squish()->toString(),
            types: array_values(array_map(static fn (string $t): CounterpartyType => CounterpartyType::from($t), (array) $this->validated('types'))),
            legalName: $optional('legal_name'),
            countryCode: $optional('country_code'),
            taxNumber: $optional('tax_number'),
            registrationNumber: $optional('registration_number'),
            email: $this->filled('email') ? strtolower(trim((string) $this->input('email'))) : null,
            phone: $optional('phone'),
            website: $optional('website'),
            address: $optional('address'),
            notes: $optional('notes'),
        );
    }
}
