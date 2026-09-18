<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Services;

use App\Domain\Intelligence\DTOs\AiPrompt;
use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\ValueObjects\FactPack;
use App\Models\AiInterpretation;
use App\Models\CaseFile;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;

/**
 * Drafts a claim letter from the case facts, for a person to edit and send. The draft is never correspondence:
 * it becomes a record only when someone saves their own edited text as a case note (ADR-057).
 *
 * A letter is the one place where an invented figure would leave the building, so the draft is checked
 * deterministically: every money or quantity figure in it must appear in the facts it was given. A draft with
 * an unsupported figure is refused, with that figure named.
 */
final readonly class DraftClaimLetter
{
    public const string PROMPT_VERSION = 'claim-letter@1';

    private const string SYSTEM = <<<'PROMPT'
        You draft claim correspondence for a bulk commodity trading and shipping company, for a human to edit and
        send. You are given a numbered list of facts the system calculated or recorded.

        Return JSON only, with this exact shape and nothing else:
        {"subject":"<one line>","body":"<the letter>"}

        Rules:
        - Every figure, date, name, reference and quantity in the letter must come from the facts. Never introduce
          one, never round one, never restate one in different units or another currency.
        - A fact marked "(not recorded)" is missing: leave it out of the letter entirely. Never write around a gap
          with a vague claim, and never assert a document exists if the facts do not say so.
        - Do not quote contract clauses, legal authorities, precedents or market practice: you have not been given
          the contract, and an invented clause reference is worse than none.
        - Plain commercial English: state what happened, what is claimed, what evidence is attached, and what we
          ask the counterparty to do by when. No threats, no legal conclusions, no flattery.
        - Leave the salutation and signature as placeholders in square brackets, e.g. [Name], so a person fills
          them in.

        Write the letter in %s.
        PROMPT;

    public function __construct(
        private CaseFactPack $facts,
        private AiGateway $gateway,
        private TenantContext $tenant,
        private ConnectionInterface $db,
    ) {}

    public function pack(CaseFile $case): FactPack
    {
        return $this->facts->for($case);
    }

    public function stored(CaseFile $case, FactPack $pack, string $locale): ?AiInterpretation
    {
        return AiInterpretation::query()
            ->where('case_file_id', $case->id)
            ->where('purpose', AiPurpose::ClaimLetter)
            ->where('fact_fingerprint', $pack->fingerprint())
            ->where('locale', $locale)
            ->with('interaction')
            ->first();
    }

    /**
     * @throws AiUnavailable
     */
    public function draft(User $actor, CaseFile $case, string $locale, bool $useStored = true): AiInterpretation
    {
        $pack = $this->pack($case);
        $stored = $useStored ? $this->stored($case, $pack, $locale) : null;
        if ($stored !== null) {
            return $stored;
        }

        $answer = $this->gateway->ask($actor, new AiPrompt(
            purpose: AiPurpose::ClaimLetter,
            version: self::PROMPT_VERSION,
            system: sprintf(self::SYSTEM, $locale === 'tr' ? 'Turkish' : 'English'),
            user: "Claim facts:\n".$pack->text(),
            maxTokens: 1500,
            subject: $case,
            locale: $locale,
        ));

        [$subject, $body] = $this->parse($answer->text);
        if ($body === '') {
            throw new AiUnavailable('ai.errors.empty');
        }

        $unsupported = $this->unsupportedFigures($body.' '.$subject, $pack);
        if ($unsupported !== []) {
            throw new AiUnavailable('ai.errors.unsupported_figures', implode(', ', array_slice($unsupported, 0, 5)));
        }

        return $this->db->transaction(function () use ($actor, $case, $pack, $locale, $answer, $subject, $body): AiInterpretation {
            $draft = AiInterpretation::query()->where('case_file_id', $case->id)->where('purpose', AiPurpose::ClaimLetter)
                ->where('fact_fingerprint', $pack->fingerprint())->where('locale', $locale)->lockForUpdate()->first() ?? new AiInterpretation;

            $draft->forceFill([
                'company_id' => $this->tenant->requireCompany()->id,
                'operation_id' => $case->operation_id,
                'case_file_id' => $case->id,
                'purpose' => AiPurpose::ClaimLetter,
                'fact_fingerprint' => $pack->fingerprint(),
                'locale' => $locale,
                'prompt_version' => self::PROMPT_VERSION,
                'facts' => $pack->text(),
                'body' => ($subject !== '' ? $subject."\n\n" : '').$body,
                'cited' => null,
                'ai_interaction_id' => $answer->interaction->id,
                'created_by_user_id' => $actor->id,
            ])->save();

            return $draft;
        });
    }

    /**
     * Money and quantity figures in the draft that do not appear in the facts, as they were written. Tokens of
     * one or two digits with no decimals (a clause number, "14 days") are left alone — the point is to catch an
     * invented amount, not to ban counting.
     *
     * Separators are read both ways (1.240 may be a thousand or one and a quarter, depending on locale), so a
     * figure counts as supported when any reading of it matches any reading of a fact. The check errs towards
     * accepting an ambiguous figure and never towards inventing one.
     *
     * @return list<string>
     */
    public function unsupportedFigures(string $text, FactPack $pack): array
    {
        $allowed = [];
        foreach ($pack->facts as $fact) {
            foreach ($this->tokens((string) $fact->value.' '.(string) $fact->note) as $token) {
                foreach ($this->readings($token) as $reading) {
                    $allowed[$reading] = true;
                }
            }
        }

        $unsupported = [];
        foreach ($this->tokens($text) as $token) {
            $readings = $this->readings($token);
            $supported = false;
            foreach ($readings as $reading) {
                $supported = $supported || isset($allowed[$reading]);
            }
            if (! $supported && ! in_array($token, $unsupported, true)) {
                $unsupported[] = $token;
            }
        }

        return $unsupported;
    }

    /**
     * Number-like tokens worth checking: anything with a separator, or three or more digits.
     *
     * @return list<string>
     */
    private function tokens(string $text): array
    {
        preg_match_all('/\d[\d.,]*/', $text, $matches);
        $tokens = [];

        foreach ($matches[0] as $raw) {
            $raw = rtrim($raw, '.,');
            $digits = preg_replace('/\D/', '', $raw) ?? '';
            if ($digits === '' || (mb_strlen($digits) <= 2 && $raw === $digits)) {
                continue;
            }
            if (! in_array($raw, $tokens, true)) {
                $tokens[] = $raw;
            }
        }

        return $tokens;
    }

    /**
     * The ways a token can be read: every separator as grouping, or the last one as a decimal point.
     *
     * @return list<string>
     */
    private function readings(string $token): array
    {
        $readings = [];
        $grouped = ltrim((string) preg_replace('/\D/', '', $token), '0');
        if ($grouped !== '') {
            $readings[] = $grouped;
        }

        if (preg_match('/^(.*)[.,](\d+)$/', $token, $parts) === 1) {
            $whole = ltrim((string) preg_replace('/\D/', '', $parts[1]), '0');
            $decimal = rtrim($parts[2], '0');
            $reading = ($whole === '' ? '0' : $whole).($decimal === '' ? '' : '.'.$decimal);
            if (! in_array($reading, $readings, true)) {
                $readings[] = $reading;
            }
        }

        return $readings;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function parse(string $answer): array
    {
        $start = strpos($answer, '{');
        $end = strrpos($answer, '}');
        $json = $start === false || $end === false || $end < $start ? '{}' : substr($answer, $start, $end - $start + 1);
        $decoded = json_decode($json, true);

        return [
            is_array($decoded) && is_string($decoded['subject'] ?? null) ? trim($decoded['subject']) : '',
            is_array($decoded) && is_string($decoded['body'] ?? null) ? trim($decoded['body']) : '',
        ];
    }
}
