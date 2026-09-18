<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Services;

use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\ValueObjects\FactPack;
use App\Models\AiInterpretation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;

/**
 * An executive reading of the portfolio roll-up: what deserves attention this week and why, citing the figures
 * it was given. Same discipline as "Explain this operation" — no new arithmetic, no uncited claim, gaps stated.
 */
final readonly class ExplainPortfolio
{
    public const string PROMPT_VERSION = 'executive@1';

    private const string SYSTEM = <<<'PROMPT'
        You brief the management of a bulk commodity trading and shipping operation. You are given a numbered
        list of figures the system calculated deterministically across the whole portfolio.

        Rules you must follow:
        - Use only the facts given. Never introduce a number, name, vessel, counterparty or rate that is not there.
        - Never recalculate, re-derive or combine the figures into new totals. Name an inconsistency; do not resolve it.
        - Cite every claim with the fact id in square brackets, like [F6]. A sentence with a figure in it must
          carry the id of the fact that figure came from.
        - A fact marked "(not recorded)" is missing data: say so plainly and what it would settle. Never guess it,
          never treat it as zero.
        - Lead with what is time-critical — a time bar, demurrage running, an invoice above what the records
          support — then what is merely large. Say what someone should do next, in concrete terms.
        - No preamble, no restating the list, no flattery.

        Write in %s. At most four short paragraphs or a short list.
        PROMPT;

    public function __construct(
        private AiGateway $gateway,
        private TenantContext $tenant,
        private ConnectionInterface $db,
    ) {}

    public function stored(FactPack $pack, string $locale): ?AiInterpretation
    {
        return AiInterpretation::query()
            ->whereNull('operation_id')
            ->where('purpose', AiPurpose::ExecutiveReading)
            ->where('fact_fingerprint', $pack->fingerprint())
            ->where('locale', $locale)
            ->with('interaction')
            ->first();
    }

    /**
     * @throws AiUnavailable
     */
    public function explain(User $actor, FactPack $pack, string $locale, bool $useStored = true): AiInterpretation
    {
        $stored = $useStored ? $this->stored($pack, $locale) : null;
        if ($stored !== null) {
            return $stored;
        }

        $answer = $this->gateway->ask($actor, new AiPrompt(
            purpose: AiPurpose::ExecutiveReading,
            version: self::PROMPT_VERSION,
            system: sprintf(self::SYSTEM, $locale === 'tr' ? 'Turkish' : 'English'),
            user: "Portfolio facts:\n".$pack->text(),
            maxTokens: 900,
            locale: $locale,
        ));

        $cited = $pack->citedIn($answer->text);
        if ($cited === []) {
            throw new AiUnavailable('ai.errors.uncited');
        }

        return $this->db->transaction(function () use ($actor, $pack, $locale, $answer, $cited): AiInterpretation {
            $interpretation = AiInterpretation::query()->whereNull('operation_id')
                ->where('purpose', AiPurpose::ExecutiveReading)
                ->where('fact_fingerprint', $pack->fingerprint())->where('locale', $locale)->lockForUpdate()->first() ?? new AiInterpretation;

            $interpretation->forceFill([
                'company_id' => $this->tenant->requireCompany()->id,
                'operation_id' => null,
                'purpose' => AiPurpose::ExecutiveReading,
                'fact_fingerprint' => $pack->fingerprint(),
                'locale' => $locale,
                'prompt_version' => self::PROMPT_VERSION,
                'facts' => $pack->text(),
                'body' => $answer->text,
                'cited' => mb_substr(implode(',', $cited), 0, 500),
                'ai_interaction_id' => $answer->interaction->id,
                'created_by_user_id' => $actor->id,
            ])->save();

            return $interpretation;
        });
    }
}
