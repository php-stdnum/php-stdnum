<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\OracleDivergence;
use Stdnum\Registry\Registry;

/*
 * The oracle-divergence gate.
 *
 * A differential comparison treats disagreement with `python-stdnum` / `stdnum-js`
 * as a finding, which is the right default and has one failure mode: a divergence
 * that is CORRECT — adopted deliberately on an authority document — gets re-reported
 * as a defect by the next comparison and "fixed" backwards. SK\Vat's removed modulus
 * and widened length and IE\Vat's suffix alphabet are two such divergences; without
 * this gate the next comparison would have "fixed" them back.
 *
 * The gate is deliberately NOT a comparison between two declarations, which would
 * only compare the register with itself. One side is the register
 * ({@see OracleDivergence}); the other is a MEASURED snapshot of the oracle's own
 * verdicts over the committed fixture corpus (`oracle-verdicts.json`), replayed
 * against this library live. Both directions fail:
 *
 *   measured divergence with no register row  -> RED  (unregistered: the next
 *                                                      comparison will call it a defect)
 *   register row that no longer diverges      -> RED  (the fix was reverted, or the
 *                                                      oracle moved under us)
 *
 * The snapshot is a set of verdicts, not code: `python-stdnum` is LGPL and is a
 * dev/CI oracle only (see README.md in this directory). It was taken by replaying
 * every fixture input through python-stdnum 2.2 (the JSON's `method` field);
 * `live-differential.php` prints verdicts and writes nothing, so refreshing the
 * snapshot means re-running that replay. Between refreshes this gate is checking us
 * against a pinned oracle, which is the point — a pinned oracle is what makes "the
 * fix was reverted" distinguishable from "the oracle changed".
 */

/** @return array{oracle:string,oracle_version:string,fixtures:array<string,array{module:list<string>,verdicts:array<string,bool|null>}>} */
function oracleSnapshot(): array
{
    static $snap = null;
    if ($snap === null) {
        $raw = file_get_contents(__DIR__.'/oracle-verdicts.json');
        expect($raw)->not->toBeFalse();
        /** @var array{oracle:string,oracle_version:string,fixtures:array<string,array{module:list<string>,verdicts:array<string,bool|null>}>} $decoded */
        $decoded = json_decode((string) $raw, true, 512, JSON_THROW_ON_ERROR);
        $snap = $decoded;
    }

    return $snap;
}

/**
 * The registry's short type name for a class — the namespace tail after `Stdnum`,
 * collapsing the `Foo\Foo` convention (`Stdnum\RO\Cnp\Cnp` publishes as `RO\Cnp`).
 * Kept local to this file deliberately: Pest loads each test file independently,
 * so a shared helper would couple this gate's availability to another test file.
 */
function divergenceTypeName(string $class): string
{
    $parts = array_slice(explode('\\', $class), 1);
    $count = count($parts);
    if ($count >= 2 && $parts[$count - 1] === $parts[$count - 2]) {
        array_pop($parts);
    }

    return implode('\\', $parts);
}

/** Fixture stem => the registered class it exercises. */
function divergenceFixtureTypes(): array
{
    return [
        'at-vat' => 'Stdnum\\AT\\Vat', 'at-vnr' => 'Stdnum\\AT\\Vnr', 'be-bis' => 'Stdnum\\BE\\Bis',
        'be-rrn' => 'Stdnum\\BE\\Rrn', 'be-vat' => 'Stdnum\\BE\\Vat', 'bg-egn' => 'Stdnum\\BG\\Egn',
        'bg-vat' => 'Stdnum\\BG\\Vat', 'cy-vat' => 'Stdnum\\CY\\Vat', 'cz-rc' => 'Stdnum\\CZ\\Rc',
        'cz-vat' => 'Stdnum\\CZ\\Vat', 'de-idnr' => 'Stdnum\\DE\\IdNr', 'de-vat' => 'Stdnum\\DE\\Vat',
        'dk-cpr' => 'Stdnum\\DK\\Cpr', 'dk-vat' => 'Stdnum\\DK\\Vat',
        'ee-isikukood' => 'Stdnum\\EE\\Isikukood', 'ee-vat' => 'Stdnum\\EE\\Vat',
        'es-dni' => 'Stdnum\\ES\\Dni', 'es-vat' => 'Stdnum\\ES\\Vat', 'eu-vat' => 'Stdnum\\EU\\Vat',
        'fi-hetu' => 'Stdnum\\FI\\Hetu', 'fi-vat' => 'Stdnum\\FI\\Vat', 'fr-nir' => 'Stdnum\\FR\\Nir',
        'fr-vat' => 'Stdnum\\FR\\Vat', 'gr-amka' => 'Stdnum\\GR\\Amka', 'gr-vat' => 'Stdnum\\GR\\Vat',
        'hr-vat' => 'Stdnum\\HR\\Vat', 'hu-adoazonosito' => 'Stdnum\\HU\\Adoazonosito',
        'hu-vat' => 'Stdnum\\HU\\Vat', 'ie-pps' => 'Stdnum\\IE\\Pps', 'ie-vat' => 'Stdnum\\IE\\Vat',
        'it-cf' => 'Stdnum\\IT\\CodiceFiscale\\CodiceFiscale', 'it-iva' => 'Stdnum\\IT\\PartitaIva\\PartitaIva',
        'lt-asmens' => 'Stdnum\\LT\\AsmensKodas', 'lt-vat' => 'Stdnum\\LT\\Vat',
        'lu-matricule' => 'Stdnum\\LU\\Matricule', 'lu-vat' => 'Stdnum\\LU\\Vat',
        'lv-personas-kods' => 'Stdnum\\LV\\PersonasKods', 'lv-vat' => 'Stdnum\\LV\\Vat',
        'mt-identity-card' => 'Stdnum\\MT\\IdentityCard', 'mt-vat' => 'Stdnum\\MT\\Vat',
        'nl-bsn' => 'Stdnum\\NL\\Bsn', 'nl-vat' => 'Stdnum\\NL\\Vat',
        'pl-pesel' => 'Stdnum\\PL\\Pesel\\Pesel', 'pl-vat' => 'Stdnum\\PL\\Vat',
        'pt-vat' => 'Stdnum\\PT\\Vat', 'ro-cnp' => 'Stdnum\\RO\\Cnp\\Cnp', 'ro-vat' => 'Stdnum\\RO\\Vat',
        'se-personnummer' => 'Stdnum\\SE\\Personnummer', 'se-samordningsnummer' => 'Stdnum\\SE\\Samordningsnummer',
        'se-vat' => 'Stdnum\\SE\\Vat', 'si-emso' => 'Stdnum\\SI\\Emso', 'si-vat' => 'Stdnum\\SI\\Vat',
        'sk-rc' => 'Stdnum\\SK\\Rc', 'sk-vat' => 'Stdnum\\SK\\Vat',
        'us-rtn' => 'Stdnum\\US\\Rtn',
    ];
}

/**
 * Replay the snapshot against THIS library and return every input where the two
 * disagree on validity, as `[class, input, ourReason|null]`.
 *
 * @return list<array{0:string,1:string,2:string|null}>
 */
function measuredDivergences(): array
{
    // The same fixed instant every oracle corpus test uses, so a date-bearing type
    // answers deterministically and a divergence is a property of the rules.
    $now = new DateTimeImmutable('2026-06-15 12:00:00', new DateTimeZone('UTC'));
    $types = divergenceFixtureTypes();
    $out = [];

    foreach (oracleSnapshot()['fixtures'] as $stem => $entry) {
        if (($entry['module'] ?? []) === []) {
            continue;   // python-stdnum does not model this identifier at all
        }
        $class = $types[$stem] ?? null;
        if ($class === null || ! class_exists($class)) {
            continue;
        }
        $wantsNow = false;
        foreach ((new ReflectionMethod($class, 'check'))->getParameters() as $p) {
            if ($p->getName() === 'now') {
                $wantsNow = true;
            }
        }
        foreach ($entry['verdicts'] as $input => $oracleValid) {
            if ($oracleValid === null) {
                continue;
            }
            $reason = $wantsNow ? $class::check((string) $input, now: $now) : $class::check((string) $input);
            if (($reason === null) !== $oracleValid) {
                $out[] = [$class, (string) $input, $reason?->value];
            }
        }
    }

    return $out;
}

/** @return iterable<array<string, mixed>> */
function divergenceRegisterRows(): iterable
{
    $keys = ['id', 'iso', 'type', 'oracle', 'oracleModule', 'direction', 'ourReason', 'basis', 'citation', 'source_reference', 'commit', 'witnesses'];

    foreach (OracleDivergence::all() as $index => $row) {
        expect(array_keys($row))->toBe($keys, "Divergence row {$index} does not have the documented keys");

        yield $row;
    }
}

it('registers every divergence the fixture corpus actually measures', function (): void {
    // DIRECTION 1 — nothing diverges silently. An unregistered divergence is one
    // the next differential comparison reports as a defect and "fixes" backwards,
    // which is how the LT\Vat regression happened.
    $registered = [];
    foreach (divergenceRegisterRows() as $row) {
        foreach ($row['witnesses'] as $w) {
            $registered['Stdnum\\'.$row['type'].'|'.$w] = $row['id'];
        }
    }

    $unregistered = [];
    foreach (measuredDivergences() as [$class, $input, $reason]) {
        // The register keys on the published short type name (RO\Cnp, not RO\Cnp\Cnp).
        $short = divergenceTypeName($class);
        if (! isset($registered['Stdnum\\'.$short.'|'.$input])) {
            $unregistered[] = sprintf('%s(%s) -> %s', $short, $input, $reason ?? 'VALID');
        }
    }

    expect($unregistered)->toBe([], sprintf(
        "%d divergence(s) from %s %s are not in Registry\\OracleDivergence.\n".
        "Each one will be reported as a defect by the next differential audit. Register it with the ".
        "sentence that justifies it, or fix it:\n  %s",
        count($unregistered),
        oracleSnapshot()['oracle'],
        oracleSnapshot()['oracle_version'],
        implode("\n  ", $unregistered),
    ));
});

it('still diverges on every witness the register claims', function (): void {
    // DIRECTION 2 — a register row is a claim that this library behaves a certain
    // way. When it stops being true the row is worse than absent: it documents a
    // divergence that no longer exists, so a reader believes a fix is in place that
    // has been reverted.
    $measured = [];
    foreach (measuredDivergences() as [$class, $input, $reason]) {
        $measured[divergenceTypeName($class).'|'.$input] = true;
    }

    $stale = [];
    foreach (divergenceRegisterRows() as $row) {
        foreach ($row['witnesses'] as $w) {
            if (! isset($measured[$row['type'].'|'.$w])) {
                $stale[] = sprintf('%s: %s(%s) no longer diverges', $row['id'], $row['type'], $w);
            }
        }
    }

    expect($stale)->toBe([], sprintf(
        "Register row(s) whose divergence is gone — the fix was reverted, or the oracle changed under us:\n  %s",
        implode("\n  ", $stale),
    ));
});

it('gives every register row a unique id, a registered type and at least one witness', function (): void {
    $registered = [];
    foreach (Registry::all() as $entry) {
        $registered[divergenceTypeName($entry['class'])] = true;
    }

    $violations = [];
    $seen = [];
    foreach (divergenceRegisterRows() as $row) {
        $id = $row['id'];
        if (isset($seen[$id])) {
            $violations[] = "duplicate id: {$id}";
        }
        $seen[$id] = true;

        if (! isset($registered[$row['type']])) {
            $violations[] = "{$id}: type {$row['type']} is not a registered number type";
        }
        if ($row['witnesses'] === []) {
            $violations[] = "{$id}: no witnesses, so nothing can be measured";
        }
    }

    expect($violations)->toBe([], implode("\n", $violations));
});

it('returns every register row in its documented shape', function (): void {
    foreach (divergenceRegisterRows() as $row) {
        expect($row['direction'])->toBeIn(['we-accept', 'we-reject'])
            ->and($row['basis'])->toBeIn(['AUTHORITY', 'POLICY', 'AUDIT'])
            ->and($row['ourReason'] === null || is_string($row['ourReason']))->toBeTrue()
            ->and($row['citation'])->toBeString()->not->toBe('')
            ->and($row['source_reference'] === null || preg_match('~^docs/(reference|development)/[a-z0-9-]+\.md#[a-z0-9-]+$~', $row['source_reference']) === 1)->toBeTrue()
            ->and($row['commit'] === null || is_string($row['commit']))->toBeTrue()
            ->and($row['witnesses'])->not->toBeEmpty();
    }
});
