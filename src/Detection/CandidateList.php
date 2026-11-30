<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Detection;

use ArrayIterator;
use Countable;
use IteratorAggregate;
use Traversable;

/**
 * The ranked result of `detect()`: candidates ordered highest-confidence-first
 *. Ranking is intrinsic — the constructor sorts by
 * corroboration depth descending, with a deterministic tie-break on the
 * number-type id, so iteration order never depends on scope-resolution order.
 *
 * The lexical tie-break gives a **stable display order**, not evidence: when the
 * top confidence is shared, {@see best()} refuses to invent a winner (returns
 * null) and {@see top()} exposes the tied equivalence class for a caller-supplied
 * jurisdictional prior.
 *
 * Ambiguity has a second source beyond a depth tie: a broad `everything()` scan
 * (every candidate flagged `broadScan`) that spans **more than one jurisdiction**.
 * Corroboration depth measures structure validated *within* a type, not which
 * country issued the value, so across jurisdictions a deeper foreign reading is a
 * coincidence, not evidence — a Latvian personas kods that also clears the Belgian
 * BIS checksum and date. Under a broad scan that spans jurisdictions,
 * {@see best()} therefore returns null and {@see isAmbiguous()} is true; a caller
 * with a jurisdictional prior reads {@see all()}. A named scope is never
 * suppressed this way, so a deliberate `region()`/`country()` query still ranks
 * its candidates.
 *
 * @implements IteratorAggregate<int, Candidate>
 */
final class CandidateList implements Countable, IteratorAggregate
{
    /**
     * @var list<Candidate>
     */
    private readonly array $candidates;

    /**
     * @param list<Candidate> $candidates
     */
    public function __construct(#[\SensitiveParameter] array $candidates)
    {
        usort(
            $candidates,
            static fn (#[\SensitiveParameter] Candidate $a, #[\SensitiveParameter] Candidate $b): int => $b->confidence() <=> $a->confidence()
                ?: strcmp($a->id, $b->id),
        );

        $this->candidates = $candidates;
    }

    /**
     * The single most-corroborated match — **only when it is unambiguous**. Returns
     * null when nothing matched *and* when the highest confidence is shared by two
     * or more candidates (a tie), because the lexical id order that breaks the tie
     * for display is not evidence and must not be handed back as an inferred winner.
     * When this returns null on a non-empty list, use {@see top()} to get the tied
     * equivalence class and apply a caller-supplied jurisdictional prior, or
     * {@see isAmbiguous()} to detect the situation.
     *
     * Returns null too when the result is a broad `everything()` scan that spans
     * more than one jurisdiction (see {@see isAmbiguous()}): depth ranks structure
     * within a type, not the issuing country, so a cross-border winner picked on
     * depth alone is false confidence, not a decision.
     */
    public function best(): ?Candidate
    {
        if ($this->isAmbiguous()) {
            return null;
        }

        return $this->candidates[0] ?? null;
    }

    /**
     * The equivalence class at the highest confidence: one candidate when the top
     * is unambiguous, several when they tie, empty when nothing matched. Ranking
     * within the tie is the same deterministic display order as {@see all()} — a
     * stable presentation order, never a claim that the first is the answer.
     *
     * @return list<Candidate>
     */
    public function top(): array
    {
        if ($this->candidates === []) {
            return [];
        }

        $topConfidence = $this->candidates[0]->confidence();
        $top = [];
        foreach ($this->candidates as $candidate) {
            if ($candidate->confidence() !== $topConfidence) {
                break; // sorted descending: the run of top-confidence matches is contiguous
            }
            $top[] = $candidate;
        }

        return $top;
    }

    /**
     * Whether the evidence fails to single out one winner, so {@see best()} returns
     * null. That happens in two ways: the highest confidence is shared by two or
     * more candidates (a depth tie), OR the result is a broad `everything()` scan
     * spanning more than one jurisdiction, where corroboration depth cannot
     * adjudicate a cross-border winner. A named scope (`country()`/`region()`/
     * `kind()`) is never ambiguous on the second ground — only the opt-in global
     * scan flags its candidates `broadScan`.
     */
    public function isAmbiguous(): bool
    {
        return count($this->top()) > 1 || $this->isCrossJurisdictionBroadScan();
    }

    /**
     * Whether this is a broad `everything()` scan (every candidate carries the
     * `broadScan` flag) whose candidates span more than one jurisdiction. In that
     * case the ranking cannot name a trustworthy winner: a deeper reading from
     * another country is a structural coincidence, not evidence of the issuer, so
     * {@see best()} must decline rather than hand back the highest-depth foreigner.
     */
    private function isCrossJurisdictionBroadScan(): bool
    {
        // A named-scope result (broadScan === false on the top candidate, which is
        // uniform per Detector construction) keeps its depth ranking untouched.
        if ($this->candidates === [] || ! $this->candidates[0]->broadScan) {
            return false;
        }

        $jurisdiction = [$this->candidates[0]->iso, $this->candidates[0]->scheme()];
        foreach ($this->candidates as $candidate) {
            if ([$candidate->iso, $candidate->scheme()] !== $jurisdiction) {
                return true; // two jurisdictions in one broad scan → unrankable
            }
        }

        return false;
    }

    public function isEmpty(): bool
    {
        return $this->candidates === [];
    }

    /**
     * Every candidate, in ranked order.
     *
     * @return list<Candidate>
     */
    public function all(): array
    {
        return $this->candidates;
    }

    public function count(): int
    {
        return count($this->candidates);
    }

    /**
     * @return Traversable<int, Candidate>
     */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->candidates);
    }
}
