<?php

declare(strict_types=1);

namespace App\Http\Requests\MasterData;

use App\Domain\Cargo\DTOs\ToleranceProfileData;
use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\Commodity;
use App\Models\Port;
use App\Models\ToleranceProfile;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ToleranceProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->commodity() instanceof Commodity && (bool) $this->user()?->can('manageTolerances', $this->commodity());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $visiblePort = function (string $attribute, mixed $value, Closure $fail): void {
            if (is_string($value) && ! Port::query()->where('ulid', $value)->exists()) {
                $fail(__('validation.exists', ['attribute' => __('cargo.tolerance.fields.'.$attribute)]));
            }
        };

        return [
            'scope' => ['required', Rule::enum(ToleranceScope::class)],
            'load_port' => ['nullable', 'string', 'ulid', $visiblePort],
            'discharge_port' => ['nullable', 'string', 'ulid', $visiblePort],
            'expected_loss_pct' => ['required', 'decimal:0,4', 'min:0', 'max:100'],
            'tolerance_pct' => ['required', 'decimal:0,4', 'min:0', 'max:100'],
            'minimum_tolerance' => ['nullable', 'decimal:0,3', 'min:0'],
            'minimum_tolerance_unit' => ['required_with:minimum_tolerance', 'nullable', Rule::enum(UnitOfMeasure::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function commodity(): ?Commodity
    {
        $commodity = $this->route('commodity');
        if ($commodity instanceof Commodity) {
            return $commodity;
        }

        $profile = $this->route('profile');

        return $profile instanceof ToleranceProfile ? $profile->loadMissing('commodity')->commodity : null;
    }

    public function toData(): ToleranceProfileData
    {
        $port = fn (string $key): ?Port => $this->filled($key) ? Port::query()->where('ulid', (string) $this->input($key))->firstOrFail() : null;
        $unit = UnitOfMeasure::tryFrom((string) $this->input('minimum_tolerance_unit'));

        return new ToleranceProfileData(
            scope: ToleranceScope::from((string) $this->input('scope')),
            expectedLossPct: (string) $this->input('expected_loss_pct'),
            tolerancePct: (string) $this->input('tolerance_pct'),
            commodity: $this->commodity(),
            loadPort: $port('load_port'),
            dischargePort: $port('discharge_port'),
            minimumTolerance: $this->filled('minimum_tolerance') && $unit !== null ? Quantity::of((string) $this->input('minimum_tolerance'), $unit) : null,
            notes: $this->filled('notes') ? trim((string) $this->input('notes')) : null,
        );
    }
}
