<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Services;

/**
 * Deterministic name matching for screening: a name matches when, after normalising, it is the same string or
 * one is a full token subset of the other ("Aurora Maritime" against "Aurora Maritime Ltd").
 *
 * Nothing fuzzy. A screening result has to be explainable to the person who has to act on it, and a similarity
 * score nobody can reproduce is not an explanation — a near miss is better handled by a human reading the list
 * than by a threshold nobody set deliberately.
 */
final class NameMatcher
{
    /** Legal forms that carry no identifying weight. */
    private const array NOISE = [
        'ltd', 'limited', 'llc', 'inc', 'incorporated', 'co', 'company', 'corp', 'corporation', 'plc', 'gmbh',
        'bv', 'nv', 'sa', 'srl', 'spa', 'as', 'a', 's', 'sas', 'oy', 'ab', 'pte', 'pty', 'jsc', 'ooo', 'pjsc',
        'ltda', 'sl', 'kft', 'zrt', 'dd', 'doo', 'ag', 'kg', 'ohg', 'sarl', 'the', 'and', 've',
        'anonim', 'sirketi', 'sti', 'tic', 'san', 'ticaret', 'sanayi',
    ];

    public function normalise(string $name): string
    {
        $name = mb_strtolower(trim($name));
        // Turkish and other diacritics fold to their base letter so "Körfez" and "Korfez" are one name.
        $name = strtr($name, [
            'ı' => 'i', 'ş' => 's', 'ğ' => 'g', 'ü' => 'u', 'ö' => 'o', 'ç' => 'c', 'â' => 'a', 'î' => 'i', 'û' => 'u',
            'é' => 'e', 'è' => 'e', 'ê' => 'e', 'á' => 'a', 'à' => 'a', 'ä' => 'a', 'å' => 'a', 'ó' => 'o', 'ô' => 'o',
            'í' => 'i', 'ú' => 'u', 'ñ' => 'n', 'ý' => 'y', 'ø' => 'o', 'æ' => 'ae', 'ß' => 'ss',
        ]);

        return trim((string) preg_replace('/\s+/', ' ', (string) preg_replace('/[^a-z0-9 ]+/', ' ', $name)));
    }

    /**
     * @return list<string>
     */
    public function tokens(string $name): array
    {
        $tokens = [];
        foreach (explode(' ', $this->normalise($name)) as $token) {
            if ($token !== '' && ! in_array($token, self::NOISE, true)) {
                $tokens[] = $token;
            }
        }

        return $tokens;
    }

    /**
     * The reason these two names match, or null when they do not.
     */
    public function reason(string $left, string $right): ?string
    {
        if ($this->normalise($left) === $this->normalise($right)) {
            return 'exact_name';
        }

        $ours = $this->tokens($left);
        $theirs = $this->tokens($right);
        if ($ours === [] || $theirs === []) {
            return null;
        }

        $shared = array_intersect($ours, $theirs);
        // One name entirely inside the other, ignoring legal forms.
        if (count($shared) === count($ours) || count($shared) === count($theirs)) {
            return 'name_contained';
        }

        return null;
    }
}
