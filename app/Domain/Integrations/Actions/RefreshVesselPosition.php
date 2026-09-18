<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Actions;

use App\Domain\Integrations\Contracts\VesselPositionProvider;
use App\Domain\Integrations\Enums\IntegrationOutcome;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Integrations\Services\IntegrationLog;
use App\Models\User;
use App\Models\Vessel;
use App\Models\VesselPositionReport;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Asks the position provider where a vessel is and keeps the answer with the provider's own timestamp. A
 * position the provider already told us about is not stored twice, so the history stays a history of
 * sightings rather than of our polling.
 */
final readonly class RefreshVesselPosition
{
    public const string INTEGRATION = 'vessel_positions';

    public function __construct(
        private VesselPositionProvider $provider,
        private IntegrationLog $log,
        private ConnectionInterface $db,
    ) {}

    /**
     * @throws IntegrationUnavailable
     */
    public function __invoke(Vessel $vessel, ?User $actor = null): ?VesselPositionReport
    {
        $startedAt = hrtime(true);

        if (! $this->provider->isConfigured()) {
            $failure = IntegrationUnavailable::notConfigured($this->provider->name());
            $this->log->record(self::INTEGRATION, $this->provider->name(), 'position', IntegrationOutcome::Skipped, $vessel->name, failure: $failure, actor: $actor);

            throw $failure;
        }

        try {
            $position = $this->provider->positionFor($vessel);
        } catch (IntegrationUnavailable $failure) {
            $this->log->record(self::INTEGRATION, $this->provider->name(), 'position', IntegrationOutcome::Failed, $vessel->name,
                latencyMs: $this->elapsed($startedAt), failure: $failure, actor: $actor);

            throw $failure;
        }

        if ($position === null) {
            $this->log->record(self::INTEGRATION, $this->provider->name(), 'position', IntegrationOutcome::Empty, $vessel->name,
                latencyMs: $this->elapsed($startedAt), actor: $actor);

            return null;
        }

        $report = $this->db->transaction(function () use ($vessel, $position): VesselPositionReport {
            $existing = VesselPositionReport::query()->where('vessel_id', $vessel->id)
                ->where('provider', $this->provider->name())
                ->where('reported_at', $position->reportedAt)->first();

            $report = $existing ?? new VesselPositionReport;
            $report->forceFill([
                'vessel_id' => $vessel->id,
                'latitude' => $position->latitude,
                'longitude' => $position->longitude,
                'speed_knots' => $position->speedKnots,
                'course_degrees' => $position->courseDegrees,
                'destination' => $position->destination,
                'navigational_status' => $position->navigationalStatus,
                'eta' => $position->eta,
                'reported_at' => $position->reportedAt,
                'fetched_at' => CarbonImmutable::now('UTC'),
                'provider' => $this->provider->name(),
            ])->save();

            return $report;
        });

        $this->log->record(self::INTEGRATION, $this->provider->name(), 'position', IntegrationOutcome::Succeeded, $vessel->name,
            items: 1, latencyMs: $this->elapsed($startedAt), actor: $actor);

        return $report;
    }

    private function elapsed(float|int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
