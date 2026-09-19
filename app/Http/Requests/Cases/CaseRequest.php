<?php

declare(strict_types=1);

namespace App\Http\Requests\Cases;

use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\CompanyMembership;
use App\Models\Counterparty;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Authorization is done by the controller (the case or operation comes from different places).
 */
final class CaseRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(CaseType::class)],
            'direction' => ['nullable', Rule::enum(ClaimDirection::class)],
            'laytime_calculation' => ['nullable', 'ulid'],
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'description' => ['nullable', 'string', 'max:5000'],
            'counterparty' => ['nullable', 'ulid', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && ! Counterparty::query()->where('ulid', $value)->exists()) {
                    $fail(__('validation.exists', ['attribute' => __('cases.fields.counterparty')]));
                }
            }],
            'owner' => ['nullable', 'ulid'],
            'currency' => ['required', 'string', 'size:3'],
            // The rate this claim is valued at; empty falls back to the rate stored for its date.
            'exchange_rate' => ['nullable', 'decimal:0,10', 'gt:0'],
            'amount_detected' => ['nullable', 'decimal:0,4', 'min:0', 'max:9999999999999999'],
            'amount_claimed' => ['nullable', 'decimal:0,4', 'min:0', 'max:9999999999999999'],
            'quantity' => ['nullable', 'decimal:0,6', 'min:0'],
            'quantity_unit' => ['nullable', 'required_with:quantity', Rule::enum(UnitOfMeasure::class)],
            'time_bar_on' => ['nullable', 'date_format:Y-m-d'],
            'evidence' => ['nullable', 'array'],
            'evidence.*' => ['string', 'max:80'],
        ];
    }

    public function toData(): CaseData
    {
        /** @var User|null $owner */
        $owner = null;
        if ($this->filled('owner')) {
            // Only members of the current company can own a case.
            $owner = CompanyMembership::query()->whereHas('user', fn ($q) => $q->where('ulid', (string) $this->input('owner')))->with('user')->first()?->user;
        }

        return new CaseData(
            type: CaseType::from((string) $this->input('type')),
            title: (string) $this->input('title'),
            currency: strtoupper((string) $this->input('currency')),
            exchangeRate: $this->filled('exchange_rate') ? (string) $this->input('exchange_rate') : null,
            description: $this->filled('description') ? (string) $this->input('description') : null,
            counterparty: $this->filled('counterparty') ? Counterparty::query()->where('ulid', (string) $this->input('counterparty'))->first() : null,
            owner: $owner,
            amountDetected: $this->filled('amount_detected') ? (string) $this->input('amount_detected') : null,
            amountClaimed: $this->filled('amount_claimed') ? (string) $this->input('amount_claimed') : null,
            quantity: $this->filled('quantity') ? Quantity::of((string) $this->input('quantity'), UnitOfMeasure::from((string) $this->input('quantity_unit'))) : null,
            direction: ClaimDirection::tryFrom((string) $this->input('direction')) ?? ClaimDirection::Receivable,
            timeBarOn: $this->filled('time_bar_on') ? (CarbonImmutable::createFromFormat('Y-m-d', (string) $this->input('time_bar_on'), 'UTC') ?: null)?->startOfDay() : null,
        );
    }
}
