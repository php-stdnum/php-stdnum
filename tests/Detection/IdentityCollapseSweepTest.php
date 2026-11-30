<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Contract\Detectable;
use Stdnum\Detection\Candidate;
use Stdnum\Detection\Detector;
use Stdnum\Detection\IdentityAlias;
use Stdnum\Detection\Scope;
use Stdnum\Iso;
use Stdnum\Kind;
use Stdnum\Registry\Registry;

/*
 * The STANDING identity-collapse sweep. It repairs the CLASS "same-identifier
 * views not collapsed consistently", not an instance: it quantifies over a synthetic
 * collision corpus and the full acceptance cross-product, and fails the build if any
 * same-jurisdiction same-identifier collision stops collapsing, if a distinct-
 * identifier collision is falsely collapsed, or if a broad scan confidently names a
 * cross-jurisdiction type that did not issue the value.
 *
 * The corpus is the repository's own committed Oracle valid vectors (blessed
 * synthetics / published illustrative examples) + deterministic fake() for the three
 * Fakeable types + a small augment of verified synthetic collision values the Oracle
 * pool does not reach. No real personal data (Privacy and disclosure): every value is
 * algorithm-constructed, a published test datum, or — the LV `3[2-9]` form — a
 * structural token carrying no birth date and no check digit at all.
 */

/** @return list<string> */
function collisionCorpus(): array
{
    $pool = [];

    foreach (glob(__DIR__ . '/../Oracle/fixtures/*.json') ?: [] as $file) {
        /** @var list<array{input?: mixed, valid?: mixed}> $rows */
        $rows = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        foreach ($rows as $row) {
            if (($row['valid'] ?? false) === true && isset($row['input']) && is_string($row['input'])) {
                $pool[$row['input']] = true;
            }
        }
    }

    // Deterministic fake() breadth for the Fakeable types (a faked PESEL that also
    // passes Luhn is a valid Partita IVA — a genuine cross-jurisdiction collision).
    $now = new DateTimeImmutable('2024-01-01', new DateTimeZone('UTC'));
    for ($seed = 1; $seed <= 8; $seed++) {
        $pool[Stdnum\PL\Pesel\Pesel::fake(seed: $seed, now: $now)->value()] = true;
        $pool[Stdnum\RO\Cnp\Cnp::fake(seed: $seed, now: $now)->value()] = true;
        $pool[Stdnum\IT\PartitaIva\PartitaIva::fake(seed: $seed)->value()] = true;
    }

    // Verified synthetic collisions the Oracle pool does not reach:
    foreach ([
        '35211899823', '36211479873', // LV dateless personas kods (no DOB, no check digit) + LV\Vat + BE\Bis
        '199812129501',               // SE personnummer — Skatteverket's published open test datum — + SE\Vat
        '195001610301',               // SE samordningsnummer — constructed synthetic — + SE\Vat
        '1008650192', '8000990709',   // AT SVNR, ARTIFICIAL date (day 65 / 99) + SE\Samordningsnummer / HU\Adoazonosito
    ] as $value) {
        $pool[$value] = true;
    }

    return array_map(strval(...), array_keys($pool));
}

/**
 * The registered types that accept a value, via the same Tier-0 primitive the
 * Detector uses.
 *
 * @return list<class-string>
 */
function collisionAcceptedBy(string $value): array
{
    $out = [];
    foreach (Registry::all() as $entry) {
        $class = $entry['class'];
        if (! is_a($class, Detectable::class, true)) {
            continue;
        }
        try {
            if ($class::tryParse($value) !== null) {
                $out[] = $class;
            }
        } catch (Throwable) {
            // a validator that throws on this shape simply does not accept it
        }
    }

    return $out;
}

/** Country or international scheme identity of a registered class-string. */
function collisionIsoOf(string $class): string
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (Registry::all() as $entry) {
            $map[$entry['class']] = $entry['iso'] ?? $entry['scheme'];
        }
    }

    return $map[$class] ?? '??';
}

/** @return array<array-key, list<class-string>> */
function collisionAcceptance(): array
{
    // Preserve the once-per-worker fixture, initialized inside the active test.
    static $accepted = null;
    if ($accepted !== null) {
        return $accepted;
    }
    $built = [];
    foreach (collisionCorpus() as $value) {
        $built[$value] = collisionAcceptedBy($value);
    }

    return $accepted = $built;
}

it('the collision corpus is live: every value still validates under at least one type', function (): void {
    $collisionAccept = collisionAcceptance();
    // Fail LOUD on a stale corpus rather than let a sweep pass vacuously because its
    // values silently stopped validating.
    $dead = [];
    foreach ($collisionAccept as $value => $types) {
        if ($types === []) {
            $dead[] = $value;
        }
    }

    expect($dead)->toBe([], 'corpus values no longer accepted by any type: ' . implode(', ', $dead));
});

it('every same-identifier VAT-view collapses into its base under a national scope', function (): void {
    $collisionAccept = collisionAcceptance();
    // For every declared same-identifier relation and every corpus value BOTH
    // accept, the VAT-view must collapse: the base survives naming the value, the
    // view is gone, and the one survivor advertises both facet sets. Quantified over
    // the whole relation, so a new same-identifier pair cannot be added without a
    // collapse.
    $detector = new Detector();
    $relation = IdentityAlias::relation();

    $firedFor = [];
    $violations = [];
    foreach ($relation as $view => $base) {
        $iso = Iso::from(collisionIsoOf($base));

        foreach ($collisionAccept as $value => $types) {
            if (! in_array($view, $types, true) || ! in_array($base, $types, true)) {
                continue;
            }
            $firedFor[$view] = ($firedFor[$view] ?? 0) + 1;

            $result = $detector->detect((string) $value, Scope::country($iso));
            $ids = array_map(static fn (Candidate $c): string => $c->id, $result->all());

            if (in_array($view, $ids, true)) {
                $violations[] = sprintf('%s: view %s NOT collapsed under country(%s)', $value, $view, $iso->value);

                continue;
            }
            if (! in_array($base, $ids, true) || $result->best()?->id !== $base) {
                $violations[] = sprintf('%s: base %s is not the resolved best() under country(%s)', $value, $base, $iso->value);

                continue;
            }
            $kinds = $result->best()?->kinds ?? [];
            if (! in_array(Kind::Vat, $kinds, true) || ! in_array(Kind::Person, $kinds, true)) {
                $violations[] = sprintf('%s: collapsed %s does not carry BOTH facet sets (kinds: %s)', $value, $base, implode(',', array_map(static fn (Kind $k): string => $k->value, $kinds)));
            }
        }
    }

    expect($violations)->toBe([], "Alias collapse violations:\n" . implode("\n", $violations));

    // Non-vacuous: every declared relation row must be exercised by the corpus.
    $unexercised = array_values(array_diff(array_keys($relation), array_keys($firedFor)));
    expect($unexercised)->toBe([], 'declared alias relations no corpus value exercised: ' . implode(', ', $unexercised));
});

it('a distinct-identifier / undetermined collision stays two tie-honest candidates', function (): void {
    $collisionAccept = collisionAcceptance();
    // The distinct-identifier pairs (SK RČ vs IČ DPH; SE personnummer /
    // samordningsnummer vs momsnr) and the provenance-undetermined IE pair are NOT in
    // the collapse relation, so both candidates must survive, and best() must be
    // honest — null, or a STRICT-depth winner, never a lexical coin-flip between
    // equal-depth readings.
    $detector = new Detector();
    $pairs = [
        [Stdnum\SK\Rc::class, Stdnum\SK\Vat::class],
        [Stdnum\SE\Personnummer::class, Stdnum\SE\Vat::class],
        [Stdnum\SE\Samordningsnummer::class, Stdnum\SE\Vat::class],
        [Stdnum\IE\Pps::class, Stdnum\IE\Vat::class],
    ];

    $fired = [];
    $violations = [];
    foreach ($pairs as [$base, $view]) {
        $iso = Iso::from(collisionIsoOf($base));
        foreach ($collisionAccept as $value => $types) {
            if (! in_array($base, $types, true) || ! in_array($view, $types, true)) {
                continue;
            }
            $key = $base . '+' . $view;
            $fired[$key] = ($fired[$key] ?? 0) + 1;

            $result = $detector->detect((string) $value, Scope::country($iso));
            $ids = array_map(static fn (Candidate $c): string => $c->id, $result->all());

            if (! in_array($base, $ids, true) || ! in_array($view, $ids, true)) {
                $violations[] = sprintf('%s: %s + %s was collapsed but is a distinct/undetermined collision', $value, $base, $view);

                continue;
            }
            // Tie-honest: null (a declared tie), or a strict-depth dominator — never
            // two equal-depth candidates with a lexical winner handed back.
            $best = $result->best();
            if ($best !== null) {
                $all = $result->all();
                $top = $all[0]->confidence();
                $second = $all[1]->confidence() ?? 0;
                if ($top === $second) {
                    $violations[] = sprintf('%s: best() named %s on an equal-depth tie (lexical coin-flip)', $value, $best->id);
                }
            }
        }
    }

    expect($violations)->toBe([], "Distinct identifier collision violations:\n" . implode("\n", $violations));
    expect(count($fired))->toBeGreaterThanOrEqual(3, 'the (ii)/undetermined pairs were not all exercised by the corpus: ' . implode(', ', array_keys($fired)));
});

it('a broad everything() scan never confidently names a cross-jurisdiction type', function (): void {
    $collisionAccept = collisionAcceptance();
    // Under everything(), a non-null best() must belong to a single jurisdiction —
    // depth cannot adjudicate across borders. Quantified over the whole corpus.
    $detector = new Detector();

    $confidentCrossJurisdiction = [];
    $crossPopulation = 0;
    foreach ($collisionAccept as $value => $types) {
        $isos = array_unique(array_map('collisionIsoOf', $types));
        if (count($isos) > 1) {
            $crossPopulation++;
        }

        $result = $detector->detect((string) $value, Scope::everything());
        $best = $result->best();
        if ($best === null) {
            continue;
        }
        $candidateIsos = array_unique(array_map(static fn (Candidate $c): string => $c->iso?->value ?? $c->scheme()?->value ?? '??', $result->all()));
        if (count($candidateIsos) > 1) {
            $confidentCrossJurisdiction[] = sprintf('%s -> best=%s across jurisdictions {%s}', $value, $best->id, implode(',', $candidateIsos));
        }
    }

    expect($confidentCrossJurisdiction)->toBe([], "everything()->best() confidently named a cross-jurisdiction type:\n" . implode("\n", $confidentCrossJurisdiction));
    // Non-vacuous: the corpus really does contain cross-jurisdiction collisions.
    expect($crossPopulation)->toBeGreaterThan(0, 'the corpus contains no cross-jurisdiction collisions — the sweep would be vacuous');
});

it('keeps an ambiguous result when an unscoped foreign match has greater depth', function (string $value, string $wouldHaveBeen): void {
    $result = Stdnum\Stdnum::detect($value, Scope::everything());

    expect($result->best())->toBeNull("everything()->best() must not name {$wouldHaveBeen} for {$value}")
        ->and($result->isAmbiguous())->toBeTrue();
})->with([
    'LV personas kods read as BE\\Bis' => ['35211899823', 'BE\\Bis'],
    'AT SVNR read as SE\\Samordningsnummer' => ['1008650192', 'SE\\Samordningsnummer'],
    'AT SVNR read as HU\\Adoazonosito' => ['8000990709', 'HU\\Adoazonosito'],
]);

it('the EU VAT dispatcher collapses into its national delegate for every national VAT with a reality corpus', function (): void {
    // The one collapse policy that already held: for every national VAT with a reality
    // corpus, its prefixed form validates as both the EU facade and the national, and
    // detection must keep exactly the national — never a facade/delegate tie.
    $detector = new Detector();

    $exercised = 0;
    $violations = [];
    foreach (Registry::byKind(Kind::Vat) as $entry) {
        $class = $entry['class'];
        if ($class === Stdnum\EU\Vat::class || ! is_a($class, \Stdnum\Contract\NationalVatNumber::class, true)) {
            continue;
        }
        $iso = strtolower($entry['iso']);
        $corpus = sprintf('%s/Reality/corpora/%s-vat-issued.json', dirname(__DIR__), $iso);
        if (! is_file($corpus)) {
            continue;
        }
        /** @var array{values?: list<string>} $decoded */
        $decoded = json_decode((string) file_get_contents($corpus), true, 512, JSON_THROW_ON_ERROR);
        $sample = $decoded['values'][0] ?? null;
        if (! is_string($sample)) {
            continue;
        }

        $prefix = $entry['iso'] === 'GR' ? 'EL' : $entry['iso'];
        $result = $detector->detect($prefix . $sample, Scope::kind(Kind::Vat));
        $ids = array_map(static fn (Candidate $c): string => $c->id, $result->all());

        if (! in_array($class, $ids, true) || in_array(Stdnum\EU\Vat::class, $ids, true) || $result->best()?->id !== $class) {
            $violations[] = sprintf('%s%s: expected best=%s with no EU facade, got %s', $prefix, $sample, $class, implode(',', $ids));

            continue;
        }
        $exercised++;
    }

    expect($violations)->toBe([], "dispatcher collapse violations:\n" . implode("\n", $violations));
    expect($exercised)->toBeGreaterThan(20, 'too few national VAT nodes exercised — the dispatcher sweep is thin');
});
