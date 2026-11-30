<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\EU;

/**
 * EU VAT dispatcher corpus. These exercise routing, not national checksums —
 * the national digits are the anchors of each national validator (Partita IVA
 * `70000000011` — algorithm-constructed synthetic; German VAT
 * `135792460`). No real VAT numbers.
 */
final class TestVectors
{
    /** Full EU VAT strings that route to a registered national validator: [input, canonical prefix, canonical]. */
    public const DISPATCHES = [
        ['IT70000000011', 'IT', 'IT70000000011'], // → Stdnum\IT\PartitaIva
        ['DE135792460', 'DE', 'DE135792460'],      // → Stdnum\DE\Vat
        ['EL060000009', 'EL', 'EL060000009'],      // Greece via its VAT prefix EL
        ['GR060000009', 'EL', 'EL060000009'],      // friendly GR input canonicalizes to EL
    ];

    /** Accepted input forms normalizing to the canonical prefix + national number: [input, canonical]. */
    public const NORMALIZES = [
        ['IT 70000000011', 'IT70000000011'],
        ['it-70000000011', 'IT70000000011'],
        ['DE 135.792.460', 'DE135792460'],
        ['  de135792460  ', 'DE135792460'],
    ];

    /**
     * Prefixes whose ISO code differs from the VAT prefix, resolved by
     * countryFor(): [prefix, expected ISO code].
     */
    public const PREFIX_RESOLVES = [
        ['IT', 'IT'],
        ['DE', 'DE'],
        ['EL', 'GR'], // Greek VAT prefix quirk
        ['el', 'GR'], // case-insensitive
    ];

    /** Prefixes that resolve to no national node (null): unknown ISO, or the EU self-prefix. */
    public const PREFIX_UNRESOLVED = ['ZZ', 'QQ', 'EU', '99'];

    /**
     * Country prefix present but no national validator registered → the
     * dispatcher reports invalid_component (not a checksum failure): [input].
     */
    public const UNSUPPORTED_COUNTRY = [
        'ZZ123456789',   // not an ISO code at all (permanently unsupported)
        'ZZ',            // the two-letter prefix is complete, even without a national part
    ];

    /** Malformed at the dispatch layer (no usable two-letter prefix) → invalid_format: [input]. */
    public const INVALID_FORMAT = [
        '135792460',   // bare national number, no prefix
        'I',           // too short
        '',            // empty
        '1T135792460', // first two chars not both letters
        'A1',          // second prefix position must also be a letter
    ];

    /**
     * Doubled country prefix: the "national number" still carries the prefix, so
     * it must NOT be stripped a second time and re-validated (Vat and online verification). Each →
     * invalid_format. Greece covers the EL/GR VAT-prefix pairings.
     */
    public const DOUBLED_PREFIX = [
        'DEDE135792460',   // DE prefix doubled
        'ITIT70000000011', // IT prefix doubled
        'ELGR090000045',   // EL prefix + GR-prefixed rest
        'ELEL090000045',
        'GRGR090000045',
        'FRFR73700000003',
        'PLPL9633973809',
    ];

    /**
     * National numbers that legitimately begin with a letter (ES CIF org-type
     * letter, ES NIE X/Y/Z, IE trailing-letter). A single prefix must still route
     * and validate — the doubled-prefix fix must not reject these (Vat and online verification).
     */
    public const LETTER_LED_VALID = [
        'ESA98927205', // ES CIF: org-type letter + Luhn control
        'ESX0000000T', // ES NIE: X/Y/Z + mod-23
        'IE1234567T',  // IE new-system check letter (OECD example)
        'IE1497955KA', // IE new-system + trailing letter (OECD example)
    ];

    /**
     * The Vat and online verification doubled-prefix guard exists on **every** national VAT node's
     * prefix-free dispatch entry ({@see \Stdnum\Contract\NationalVatNumber::fromNationalNumber}),
     * yet the dispatcher-level {@see self::DOUBLED_PREFIX} corpus only exercises a
     * handful of countries — leaving the guard in the other national validators
     * reachable but untested. This corpus closes that gap for all 27 nodes.
     *
     * Each row is `[national class-string, VAT prefix, valid prefixed number P+N]`.
     * The `P+N` value is a **committed, oracle/spec-sourced valid** national VAT in
     * its EU-prefixed form, taken verbatim from that country's fixture under
     * `tests/Oracle/fixtures/` (never computed by running the validator, per
     * CONTRIBUTING, *Adding a country* §3). Because `P+N` already leads with the
     * prefix:
     *
     *  - `Class::fromNationalNumber('P'.N)` must reject it as a doubled prefix
     *    (the dispatch entry does not strip a second prefix); and
     *  - `EU\Vat::check('P'.'P'.N)` — the doubled form the dispatcher receives —
     *    must resolve to InvalidFormat, propagated from that national guard.
     *
     * This is exactly the `P+N` / `P+P+N` construction Vat and online verification's own no-false-
     * negative harness used. Greece is keyed by its VAT prefix `EL` (not `GR`).
     *
     * @var array<string, array{class-string<\Stdnum\Contract\NationalVatNumber>, string, string}>
     */
    public const NATIONAL_DOUBLED_PREFIX = [
        'AT' => [\Stdnum\AT\Vat::class, 'AT', 'ATU12345675'],                 // at-vat.json
        'BE' => [\Stdnum\BE\Vat::class, 'BE', 'BE0700000005'],                // be-vat.json / eu-vat.json
        'BG' => [\Stdnum\BG\Vat::class, 'BG', 'BG700000007'],                 // bg-vat.json
        'CY' => [\Stdnum\CY\Vat::class, 'CY', 'CY00112233T'],                 // cy-vat.json
        'CZ' => [\Stdnum\CZ\Vat::class, 'CZ', 'CZ81716753'],                  // cz-vat.json
        'DE' => [\Stdnum\DE\Vat::class, 'DE', 'DE135792460'],                 // de-vat.json / eu-vat.json
        'DK' => [\Stdnum\DK\Vat::class, 'DK', 'DK31000009'],                  // dk-vat.json / eu-vat.json
        'EE' => [\Stdnum\EE\Vat::class, 'EE', 'EE123456780'],                 // ee-vat.json
        'ES' => [\Stdnum\ES\Vat::class, 'ES', 'ESB60637865'],                 // es-vat.json (CIF, org-type B)
        'FI' => [\Stdnum\FI\Vat::class, 'FI', 'FI30000001'],                  // fi-vat.json
        'FR' => [\Stdnum\FR\Vat::class, 'FR', 'FR73700000003'],               // fr-vat.json / eu-vat.json
        'GR' => [\Stdnum\GR\Vat::class, 'EL', 'EL060000009'],                 // gr-vat.json (VAT prefix EL)
        'HR' => [\Stdnum\HR\Vat::class, 'HR', 'HR70000000004'],               // hr-vat.json
        'HU' => [\Stdnum\HU\Vat::class, 'HU', 'HU71000000'],                  // hu-vat.json / eu-vat.json
        'IE' => [\Stdnum\IE\Vat::class, 'IE', 'IE6238994G'],                  // ie-vat.json
        'IT' => [\Stdnum\IT\PartitaIva\PartitaIva::class, 'IT', 'IT70000000011'], // it-iva.json / eu-vat.json
        'LT' => [\Stdnum\LT\Vat::class, 'LT', 'LT210000011'],                 // lt-vat.json
        'LU' => [\Stdnum\LU\Vat::class, 'LU', 'LU70000015'],                  // lu-vat.json / eu-vat.json
        'LV' => [\Stdnum\LV\Vat::class, 'LV', 'LV52000000000'],               // lv-vat.json
        'MT' => [\Stdnum\MT\Vat::class, 'MT', 'MT12345671'],                  // mt-vat.json
        'NL' => [\Stdnum\NL\Vat::class, 'NL', 'NL000099998B57'],              // nl-vat.json
        'PL' => [\Stdnum\PL\Vat::class, 'PL', 'PL2234567895'],                // pl-vat.json
        'PT' => [\Stdnum\PT\Vat::class, 'PT', 'PT111111110'],                 // pt-vat.json
        'RO' => [\Stdnum\RO\Vat::class, 'RO', 'RO11111110'],                  // ro-vat.json
        'SE' => [\Stdnum\SE\Vat::class, 'SE', 'SE222222222201'],              // se-vat.json
        'SI' => [\Stdnum\SI\Vat::class, 'SI', 'SI30000009'],                  // si-vat.json
        'SK' => [\Stdnum\SK\Vat::class, 'SK', 'SK1122334455'],                // sk-vat.json
    ];
}
