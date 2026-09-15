<?php

declare(strict_types=1);

namespace App\Domain\Cargo\Actions;

use App\Domain\Cargo\DTOs\ToleranceProfileData;
use App\Domain\Cargo\Exceptions\InvalidCargoDefinition;
use App\Models\ToleranceProfile;
use Brick\Math\BigDecimal;
use Illuminate\Database\ConnectionInterface;

final readonly class SaveToleranceProfile
{
    public function __construct(private ConnectionInterface $db) {}

    public function __invoke(ToleranceProfileData $data, ?ToleranceProfile $profile = null): ToleranceProfile
    {
        foreach (['expectedLossPct' => $data->expectedLossPct, 'tolerancePct' => $data->tolerancePct] as $value) {
            $decimal = BigDecimal::of($value);
            if ($decimal->isNegative() || $decimal->isGreaterThan(100)) {
                throw new InvalidCargoDefinition('tolerance_pct', 'cargo.errors.percentage_range');
            }
        }

        if ($data->minimumTolerance !== null && $data->commodity !== null
            && $data->minimumTolerance->dimension !== $data->commodity->primary_measure->dimension()) {
            throw new InvalidCargoDefinition('minimum_tolerance', 'cargo.errors.unit_dimension');
        }

        return $this->db->transaction(function () use ($data, $profile): ToleranceProfile {
            // One profile per (commodity, load port, discharge port, scope); NULL means "any".
            $duplicate = ToleranceProfile::query()
                ->where('scope', $data->scope)
                ->when($data->commodity, fn ($q, $c) => $q->where('commodity_id', $c->id), fn ($q) => $q->whereNull('commodity_id'))
                ->when($data->loadPort, fn ($q, $p) => $q->where('load_port_id', $p->id), fn ($q) => $q->whereNull('load_port_id'))
                ->when($data->dischargePort, fn ($q, $p) => $q->where('discharge_port_id', $p->id), fn ($q) => $q->whereNull('discharge_port_id'))
                ->when($profile, fn ($q, $p) => $q->whereKeyNot($p->id))
                ->lockForUpdate()
                ->exists();

            if ($duplicate) {
                throw new InvalidCargoDefinition('scope', 'cargo.errors.profile_exists');
            }

            $profile ??= new ToleranceProfile;
            $profile->fill([
                'commodity_id' => $data->commodity?->id,
                'load_port_id' => $data->loadPort?->id,
                'discharge_port_id' => $data->dischargePort?->id,
                'scope' => $data->scope,
                'expected_loss_pct' => $data->expectedLossPct,
                'tolerance_pct' => $data->tolerancePct,
                'minimum_tolerance_base' => $data->minimumTolerance?->toStorage(),
                'notes' => $data->notes,
            ])->save();

            return $profile;
        });
    }
}
