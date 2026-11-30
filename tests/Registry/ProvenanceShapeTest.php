<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

use Stdnum\Registry\Provenance;
use Stdnum\Registry\Registry;

/*
 * Registry\Provenance is public data: every enforced constant that is not
 * primary-sourced, with its grade and what would close it. This pins the shape
 * each row promises in the ProvenanceEntry type — a consumer reading a row must
 * find these fields — not the prose in them.
 */

it('returns every provenance row in its documented shape', function (): void {
    $rows = Provenance::all();
    $registered = array_column(Registry::all(), 'class');

    expect($rows)->not->toBeEmpty();

    $ids = [];
    foreach ($rows as $row) {
        $keys = array_keys($row);
        sort($keys);
        $expected = ['closes', 'constant', 'grade', 'id', 'iso', 'searched', 'source_reference', 'type'];
        $global = ($row['scheme'] ?? null) === 'global';
        if ($global) {
            $expected[] = 'scheme';
            sort($expected);
        }
        if (array_key_exists('excuses', $row)) {
            $expected[] = 'excuses';
            sort($expected);
            expect($row['excuses'])->toBeArray()->not->toBeEmpty();
        }

        expect($keys)->toBe($expected);

        // `type` is the short type name: `CZ\Vat` for Stdnum\CZ\Vat, `RO\Cnp` for
        // the namespaced Stdnum\RO\Cnp\Cnp.
        $last = substr((string) strrchr('\\'.$row['type'], '\\'), 1);
        $class = in_array('Stdnum\\'.$row['type'], $registered, true)
            ? 'Stdnum\\'.$row['type']
            : 'Stdnum\\'.$row['type'].'\\'.$last;

        expect($row['id'])->toMatch('/^[a-z0-9]+(-[a-z0-9]+)+$/')
            ->and($registered)->toContain($class)
            ->and($row['grade'])->toBeIn(['CORROBORATED', 'UNSOURCED'])
            ->and($row['source_reference'])->toMatch('~^docs/(reference|development)/[a-z0-9-]+\.md#[a-z0-9-]+$~')
            ->and(trim($row['constant']))->not->toBe('')
            ->and(trim($row['searched']))->not->toBe('')
            ->and(trim($row['closes']))->not->toBe('');
        if ($global) {
            expect($row['iso'])->toBeNull()
                ->and(str_starts_with($row['type'], 'Global\\'))->toBeTrue("{$row['id']}: type and scheme disagree");
        } else {
            expect($row['iso'])->toMatch('/^[A-Z]{2}$/')
                ->and(str_starts_with($row['type'], $row['iso'].'\\'))->toBeTrue("{$row['id']}: type and iso disagree");
        }
        $ids[] = $row['id'];
    }

    expect(array_unique($ids))->toBe($ids, 'every provenance row has a unique id');
});

/*
 * The Bulgarian NSI publishes the ЛНЧ weights in its 2014 Приложение 6; the
 * other NRA term has a different witness and needs its own grade and row.
 */
it('records the BG VAT ЛНЧ weights and the "other" NRA weights as two CORROBORATED rows', function (): void {
    $byId = array_column(Provenance::all(), null, 'id');

    foreach (['bg-vat-lnch-checksum', 'bg-vat-other-checksum'] as $id) {
        expect($byId)->toHaveKey($id)
            ->and($byId[$id]['type'])->toBe('BG\\Vat')
            ->and($byId[$id]['grade'])->toBe('CORROBORATED')
            ->and($byId[$id]['source_reference'])->toBe('docs/reference/bg.md#bg-vat-provenance');
    }
});

/*
 * The register's scope is every sub-SOURCED rule that decides a verdict, in
 * either direction, yet 21 such rules had no row — the deliberate VAT acceptances among
 * them. Each row is pinned here with the verdict that shows the rule at work (values are
 * synthetic, or an authority's own published number), so a row cannot outlive its rule
 * unnoticed and the rule cannot change without its row.
 */
it('declares each verdict-deciding sub-SOURCED rule with the verdict it decides', function (string $id, string $grade, string $class, string $value, ?string $reason, ?string $now): void {
    $row = array_column(Provenance::all(), null, 'id')[$id] ?? null;

    expect($row)->not->toBeNull("register row {$id}")
        ->and($row['grade'] ?? null)->toBe($grade)
        ->and('Stdnum\\'.($row['type'] ?? ''))->toBeIn([$class, substr($class, 0, (int) strrpos($class, '\\'))]);

    $answer = $now === null
        ? $class::check($value)
        : $class::check($value, now: new DateTimeImmutable($now, new DateTimeZone('UTC')));

    expect($answer?->value)->toBe($reason);
})->with([
    ['nl-bsn-reject-all-zero', 'CORROBORATED', 'Stdnum\\NL\\Bsn', '000000000', 'invalid_format', null],
    ['au-tfn-mod11', 'CORROBORATED', 'Stdnum\\AU\\Tfn', '123456782', null, null],
    ['au-tfn-eight-digit-scope', 'CORROBORATED', 'Stdnum\\AU\\Tfn', '12345679', null, null],
    ['au-tfn-eight-zero-sentinel', 'UNSOURCED', 'Stdnum\\AU\\Tfn', '00000000', 'invalid_component', null],
    ['au-tfn-holder-possibility', 'UNSOURCED', 'Stdnum\\AU\\Tfn', '000000019', null, null],
    ['ca-sin-luhn-orientation', 'CORROBORATED', 'Stdnum\\CA\\Sin', '123456782', null, null],
    ['ca-sin-broad-prefix-policy', 'UNSOURCED', 'Stdnum\\CA\\Sin', '000000018', null, null],
    ['ca-trust-account-number-formation', 'UNSOURCED', 'Stdnum\\CA\\TrustAccountNumber', 'T00000000', null, null],
    ['be-bis-counter-range', 'UNSOURCED', 'Stdnum\\BE\\Bis', '75451500082', null, null],
    ['be-bis-counter-range', 'UNSOURCED', 'Stdnum\\BE\\Bis', '75451599953', null, null],
    ['it-partitaiva-luhn-attachment', 'CORROBORATED', 'Stdnum\\IT\\PartitaIva\\PartitaIva', '06363391002', 'invalid_checksum', null],
    ['cy-vat-tin-attachment', 'CORROBORATED', 'Stdnum\\CY\\Vat', '00123123U', 'invalid_checksum', null],
    ['nl-vat-mod97-noncanonical', 'UNSOURCED', 'Stdnum\\NL\\Vat', 'NL100000078B00', null, null],
    ['pt-vat-nif-checkdigit', 'CORROBORATED', 'Stdnum\\PT\\Vat', '400000009', 'invalid_checksum', null],
    ['lv-vat-century-extrapolation', 'UNSOURCED', 'Stdnum\\LV\\Vat', '01010030006', null, '2100-01-02'],
    ['be-vat-zero-body', 'UNSOURCED', 'Stdnum\\BE\\Vat', '0000000097', null, null],
    ['de-vat-leading-zero', 'UNSOURCED', 'Stdnum\\DE\\Vat', '000000003', null, null],
    ['ie-vat-old-style-symbols', 'CORROBORATED', 'Stdnum\\IE\\Vat', '0+00000W', null, null],
    ['ie-vat-old-style-check', 'CORROBORATED', 'Stdnum\\IE\\Vat', '0A00000A', 'invalid_checksum', null],
    ['it-partitaiva-office-code-unchecked', 'UNSOURCED', 'Stdnum\\IT\\PartitaIva\\PartitaIva', '00000000000', null, null],
    ['nl-vat-zero-parts', 'UNSOURCED', 'Stdnum\\NL\\Vat', '000000000B00', null, null],
    ['cz-vat-ico-leading-9', 'UNSOURCED', 'Stdnum\\CZ\\Vat', '90000005', null, null],
    ['cz-vat-vcp-no-checkdigit', 'UNSOURCED', 'Stdnum\\CZ\\Vat', '600000000', null, null],
    ['ee-vat-no-prefix-rule', 'UNSOURCED', 'Stdnum\\EE\\Vat', '000000000', null, null],
    ['mt-vat-leading-zero', 'UNSOURCED', 'Stdnum\\MT\\Vat', '01000033', null, null],
    ['mt-vat-check-pair-range', 'UNSOURCED', 'Stdnum\\MT\\Vat', '00000037', null, null],
    ['cy-vat-no-12-rule', 'UNSOURCED', 'Stdnum\\CY\\Vat', '12345678F', null, null],
    ['gr-vat-no-allocation-rule', 'UNSOURCED', 'Stdnum\\GR\\Vat', '600000007', null, null],
    ['pt-vat-no-category-whitelist', 'UNSOURCED', 'Stdnum\\PT\\Vat', '400000008', null, null],
    // The IČO check digit is CORROBORATED — the Ministry of Finance catalogue is not the issuer's text.
    ['cz-vat-ico-checksum', 'CORROBORATED', 'Stdnum\\CZ\\Vat', '12345678', 'invalid_checksum', null],
    // The DIČ's digit counts the OECD sheet alone states: seven digits are no form; a nine-digit
    // value beginning with 6 is the VČP, accepted on structure.
    ['cz-vat-ico-eight-digits', 'CORROBORATED', 'Stdnum\\CZ\\Vat', '1234567', 'invalid_length', null],
    ['cz-vat-vcp-leading-6', 'CORROBORATED', 'Stdnum\\CZ\\Vat', '612345678', null, null],
    // The national-register mirror accepts partial dates without a supporting published rule.
    ['be-bis-month-unknown-day-tail', 'UNSOURCED', 'Stdnum\\BE\\Bis', '88409900130', null, null],
    ['be-rrn-known-month-day-00', 'UNSOURCED', 'Stdnum\\BE\\Rrn', '85070003355', null, null],
    // The former Bucharest sectors' cutoff: 4 August 1979 is the date the repealed civil-status
    // methodology records; Decree 284/1979, which abolished the sectors, states no date.
    ['ro-cnp-defunct-sector-cutoff', 'CORROBORATED', 'Stdnum\\RO\\Cnp\\Cnp', '1790804471011', 'defunct_county', null],
]);
