<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\ValueObjects;

/**
 * Everything a model is allowed to reason about for one operation: deterministic figures only, each with an
 * id to cite. The fingerprint is the cache key — the same facts always get the same explanation, and a
 * changed figure invalidates the answer instead of leaving a stale one on screen.
 */
final readonly class FactPack
{
    /**
     * @param  list<Fact>  $facts
     */
    public function __construct(public array $facts) {}

    public function fingerprint(): string
    {
        return hash('sha256', implode("\n", array_map(
            fn (Fact $fact) => $fact->key.'='.($fact->value ?? '∅').'@'.($fact->confidence->value ?? '-'),
            $this->facts,
        )));
    }

    public function text(): string
    {
        return implode("\n", array_map(fn (Fact $fact) => $fact->line(), $this->facts));
    }

    /**
     * @return list<string>
     */
    public function ids(): array
    {
        return array_map(fn (Fact $fact) => $fact->id, $this->facts);
    }

    /**
     * @return list<Fact>
     */
    public function missing(): array
    {
        return array_values(array_filter($this->facts, fn (Fact $fact) => $fact->isMissing()));
    }

    public function fact(string $id): ?Fact
    {
        foreach ($this->facts as $fact) {
            if ($fact->id === $id) {
                return $fact;
            }
        }

        return null;
    }

    /**
     * The ids an answer actually cites, in the order they first appear.
     *
     * @return list<string>
     */
    public function citedIn(string $answer): array
    {
        preg_match_all('/\[(F\d+)]/', $answer, $matches);
        $cited = [];
        foreach ($matches[1] as $id) {
            if (in_array($id, $this->ids(), true) && ! in_array($id, $cited, true)) {
                $cited[] = $id;
            }
        }

        return $cited;
    }
}
