<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Integrations\Contracts\SanctionsList;
use App\Domain\Integrations\Enums\IntegrationOutcome;
use App\Domain\Integrations\Enums\ScreeningOutcome;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Integrations\Services\IntegrationLog;
use App\Models\Counterparty;
use App\Models\SanctionsScreening;
use App\Models\User;
use App\Models\Vessel;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Screens a counterparty or a vessel against the configured list and records what came back, including a clean
 * result — "we checked on this date against this list version" is the answer a compliance question needs, and
 * an absent record is not that answer.
 *
 * A hit blocks nothing. It is recorded, shown on the party's own screen and raised as an exception on the
 * operations that involve them, for a person to clear with a reason or act on.
 */
final readonly class ScreenForSanctions
{
    public const string INTEGRATION = 'sanctions';

    public function __construct(
        private SanctionsList $list,
        private IntegrationLog $log,
        private AuditLogger $audit,
        private ConnectionInterface $db,
    ) {}

    /**
     * @throws IntegrationUnavailable
     */
    public function __invoke(Counterparty|Vessel $subject, ?User $actor = null): SanctionsScreening
    {
        [$name, $identifiers] = $this->subjectOf($subject);
        $startedAt = hrtime(true);

        if (! $this->list->isConfigured()) {
            $failure = IntegrationUnavailable::notConfigured($this->list->name());
            $this->log->record(self::INTEGRATION, $this->list->name(), 'screen', IntegrationOutcome::Skipped, $name, failure: $failure, actor: $actor);

            throw $failure;
        }

        try {
            $matches = $this->list->screen($name, $identifiers);
            $version = $this->list->version();
        } catch (IntegrationUnavailable $failure) {
            $this->log->record(self::INTEGRATION, $this->list->name(), 'screen', IntegrationOutcome::Failed, $name,
                latencyMs: $this->elapsed($startedAt), failure: $failure, actor: $actor);

            throw $failure;
        }

        $this->log->record(self::INTEGRATION, $this->list->name(), 'screen',
            $matches === [] ? IntegrationOutcome::Empty : IntegrationOutcome::Succeeded,
            $name, items: count($matches), latencyMs: $this->elapsed($startedAt), actor: $actor);

        return $this->db->transaction(function () use ($subject, $actor, $name, $matches, $version): SanctionsScreening {
            $screening = new SanctionsScreening;
            $screening->forceFill([
                'subject_type' => $subject->getMorphClass(),
                'subject_id' => $subject->getKey(),
                'screened_name' => mb_substr($name, 0, 200),
                'provider' => $this->list->name(),
                'list_version' => $version,
                'outcome' => $matches === [] ? ScreeningOutcome::Clear : ScreeningOutcome::Hit,
                'match_count' => count($matches),
                'matches' => $matches === [] ? null : array_map(fn ($match) => $match->toArray(), $matches),
                'screened_by_user_id' => $actor?->id,
                'screened_at' => CarbonImmutable::now('UTC'),
            ])->save();

            return $screening;
        });
    }

    /**
     * A person's decision on a hit, with the reason they went ahead. The matches stay on the record.
     */
    public function clear(User $actor, SanctionsScreening $screening, string $reason): SanctionsScreening
    {
        return $this->db->transaction(function () use ($actor, $screening, $reason): SanctionsScreening {
            $screening->forceFill([
                'outcome' => ScreeningOutcome::Cleared,
                'cleared_reason' => mb_substr(trim($reason), 0, 500),
                'cleared_by_user_id' => $actor->id,
                'cleared_at' => CarbonImmutable::now('UTC'),
            ])->save();

            $this->audit->record(AuditEvent::SanctionsHitCleared, $screening, ['outcome' => ScreeningOutcome::Hit->value],
                ['outcome' => ScreeningOutcome::Cleared->value], ['name' => $screening->screened_name, 'list_version' => $screening->list_version],
                reason: $screening->cleared_reason, actor: $actor);

            return $screening;
        });
    }

    /**
     * @return array{0: string, 1: list<string>}
     */
    private function subjectOf(Counterparty|Vessel $subject): array
    {
        return $subject instanceof Counterparty
            ? [$subject->legal_name ?? $subject->name, array_values(array_filter([$subject->registration_number, $subject->tax_number]))]
            : [$subject->name, array_values(array_filter([$subject->imo_number, $subject->mmsi]))];
    }

    private function elapsed(float|int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
