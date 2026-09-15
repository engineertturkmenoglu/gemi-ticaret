<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Models\Port;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\Intl\Countries;

final class PortRequest extends FormRequest
{
    public function authorize(): bool
    {
        $port = $this->route('port');

        return $port instanceof Port
            ? (bool) $this->user()?->can('update', $port)
            : (bool) $this->user()?->can('create', Port::class);
    }

    protected function prepareForValidation(): void
    {
        if ($this->filled('unlocode')) {
            $this->merge(['unlocode' => strtoupper(str_replace(' ', '', (string) $this->input('unlocode')))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $port = $this->route('port');

        return [
            'name' => ['required', 'string', 'max:150'],
            // UN/LOCODE: 2-letter country + 3 alphanumerics (digits 2-9 allowed).
            'unlocode' => ['nullable', 'string', 'regex:/^[A-Z]{2}[A-Z2-9]{3}$/', function (string $attribute, mixed $value, Closure $fail) use ($port): void {
                $taken = Port::query()->where('unlocode', $value)
                    ->when($port instanceof Port ? $port->id : null, fn ($q, int $id) => $q->whereKeyNot($id))
                    ->exists();
                if ($taken) {
                    $fail(__('ports.errors.unlocode_exists'));
                }
            }],
            'country_code' => ['required', 'string', Rule::in(Countries::getCountryCodes())],
            'timezone' => ['required', 'string', 'timezone:all'],
            'latitude' => ['nullable', 'decimal:0,6', 'between:-90,90'],
            'longitude' => ['nullable', 'decimal:0,6', 'between:-180,180'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesForPort(): array
    {
        return [
            'name' => $this->string('name')->squish()->toString(),
            'unlocode' => $this->filled('unlocode') ? (string) $this->input('unlocode') : null,
            'country_code' => (string) $this->input('country_code'),
            'timezone' => (string) $this->input('timezone'),
            'latitude' => $this->filled('latitude') ? (string) $this->input('latitude') : null,
            'longitude' => $this->filled('longitude') ? (string) $this->input('longitude') : null,
        ];
    }
}
