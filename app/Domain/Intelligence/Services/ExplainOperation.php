<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Services;

use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\ValueObjects\FactPack;
use App\Models\AiInterpretation;
use App\Models\Operation;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;

/**
 * "Explain this operation": a reading of the deterministic figures, never a new calculation.
 *
 * The model is given the fact pack and nothing else, and must cite the fact ids it uses. An answer that
 * cites nothing is refused rather than shown, because an uncited claim cannot be traced back to a record.
 * The same facts reuse the stored answer, so asking twice costs nothing and a changed figure — not a timer —
 * is what makes an explanation stale.
 */
final readonly class ExplainOperation
{
    public const string PROMPT_VERSION = 'explain@1';

    private const string SYSTEM = <<<'PROMPT'
        You read figures for a cargo operations team: bulk commodity trading, vessel discharge, truck haulage,
        laytime and claims. You are given a numbered list of facts that the system calculated deterministically.

        Rules you must follow:
        - Use only the facts given. Never introduce a number, date, name, rate or contractual term that is not there.
        - Never recalculate, re-derive, correct or combine the figures into new totals. If two facts look
          inconsistent, say so and name both.
        - Cite every claim with the fact id in square brackets, like [F4]. A sentence with a figure in it must
          carry the id of the fact that figure came from.
        - A fact marked "(not recorded)" is missing data. Say plainly that it is missing and what it would settle.
          Never guess it, and never treat a missing figure as zero.
        - Respect the confidence labels: an estimated figure must not be presented as established.
        - Be useful and brief: what is happening, what is at risk in money or time, and what someone should do
          next. No preamble, no restating the whole list, no flattery.

        Write in %s. Answer in at most four short paragraphs or a short list.
        PROMPT;

    public function __construct(
        private OperationFactPack $facts,
        private AiGateway $gateway,
        private ConnectionInterface $db,
    ) {}

    public function pack(Operation $operation): FactPack
    {
        return $this->facts->for($operation);
    }

    /**
     * The stored answer for exactly these facts, if one exists.
     */
    public function stored(Operation $operation, FactPack $pack, string $locale): ?AiInterpretation
    {
        return AiInterpretation::query()
            ->where('operation_id', $operation->id)
            ->where('purpose', AiPurpose::ExplainOperation)
            ->where('fact_fingerprint', $pack->fingerprint())
            ->where('locale', $locale)
            ->with('interaction')
            ->first();
    }

    /**
     * @throws AiUnavailable
     */
    public function explain(User $actor, Operation $operation, string $locale, bool $useStored = true): AiInterpretation
    {
        $pack = $this->pack($operation);
        $stored = $useStored ? $this->stored($operation, $pack, $locale) : null;
        if ($stored !== null) {
            return $stored;
        }

        $answer = $this->gateway->ask($actor, new AiPrompt(
            purpose: AiPurpose::ExplainOperation,
            version: self::PROMPT_VERSION,
            system: sprintf(self::SYSTEM, $locale === 'tr' ? 'Turkish' : 'English'),
            user: "Operation facts:\n".$pack->text(),
            maxTokens: 900,
            subject: $operation,
            locale: $locale,
        ));

        $cited = $pack->citedIn($answer->text);
        if ($cited === []) {
            throw new AiUnavailable('ai.errors.uncited');
        }

        return $this->db->transaction(function () use ($actor, $operation, $pack, $locale, $answer, $cited): AiInterpretation {
            $interpretation = AiInterpretation::query()
                ->where('operation_id', $operation->id)->where('purpose', AiPurpose::ExplainOperation)
                ->where('fact_fingerprint', $pack->fingerprint())->where('locale', $locale)->lockForUpdate()->first() ?? new AiInterpretation;

            $interpretation->forceFill([
                'company_id' => $operation->company_id,
                'operation_id' => $operation->id,
                'purpose' => AiPurpose::ExplainOperation,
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
