<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\FR\Vat;

/**
 * French VAT (n° TVA) test corpus. `73700000003` and `62720000009` are
 * algorithm-constructed synthetic anchors (VIES-unassigned) whose
 * numeric key is computed by the mod-97 key formula (corroborated, not published —
 * FR VAT (n° TVA)) over a Luhn-valid SIREN; `0B730000007` and `0K740000005` are synthetic
 * alphanumeric-key anchors, and `24895598514` is a wrong-key negative. No real VAT
 * numbers. Cross-checked against python-stdnum `fr/tva`: the numeric keys agree,
 * while the synthetic alphanumeric keys (accepted on structure alone) and the
 * `I`/`O` key we do not exclude are permissive divergences recorded in the oracle
 * corpus (FR VAT (n° TVA)).
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic anchor: numeric key over a Luhn-valid SIREN. */
    public const PUBLISHED = '73700000003';

    /** Valid all-numeric keys: key == (SIREN·100 + 12) mod 97, SIREN Luhn-valid. */
    public const VALID_NUMERIC_KEY = ['73700000003', '62720000009', '08681634648', '89383474814', '81385623814'];

    /**
     * Valid Monaco number: the `000`-prefixed pseudo-SIREN is exempt from the
     * Luhn check (valid n° TVA, not a Luhn-valid SIREN); the numeric key still
     * applies.
     */
    public const VALID_MONACO = ['15000000001'];

    /**
     * Valid alphanumeric (new-style) keys — accepted on structure + SIREN Luhn;
     * the letter-key algorithm is unsourced and deferred to VIES (FR VAT (n° TVA)).
     */
    public const VALID_ALPHANUMERIC_KEY = ['0B730000007', '0K740000005', 'ZU383474814'];

    /** Every valid form, for the top-level acceptance test. */
    public const VALID = [
        '73700000003', '62720000009', '08681634648', '89383474814', '81385623814',
        '15000000001', '0B730000007', '0K740000005', 'ZU383474814',
    ];

    /**
     * Permissively accepted, but rejected by python-stdnum — a documented
     * residual false positive deferred to VIES (FR VAT (n° TVA)): an alphanumeric key
     * whose (unsourced) formula the oracle rejects, and an `I`/`O` key the
     * oracle excludes.
     */
    public const VALID_PERMISSIVE = ['AA383474814', 'IO285101119'];

    /**
     * Accepted input forms that normalize to the canonical 11-character value:
     * [input, canonical]. Separators, whitespace, a leading `FR` prefix and
     * lower case are all stripped/upcased.
     */
    public const NORMALIZES = [
        ['FR73700000003', '73700000003'],
        ['FR 73 700 000 003', '73700000003'],
        ['fr73700000003', '73700000003'],
        ['73.700.000.003', '73700000003'],
    ];

    /**
     * Structurally valid, fails a checksum -> InvalidChecksum: a wrong numeric
     * key (first two) and a one-digit SIREN mutation that breaks its Luhn (last).
     */
    public const INVALID_CHECKSUM = ['24895598514', '31734820078', '55696232421'];

    /** Right shape, wrong length -> InvalidLength. */
    public const INVALID_LENGTH = ['5569623242', '737000000035'];

    /** Wrong character class (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['4@700000003', 'AB12345678X', ''];
}
