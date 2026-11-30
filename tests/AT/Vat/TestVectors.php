<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\AT\Vat;

/**
 * Austrian VAT (UID) test corpus. `U12345675` is an algorithm-constructed
 * synthetic; `U10223006` is the Bundesministerium für Finanzen's own sample
 * (check digit 6): «Information über die Konstruktionsregeln der
 * Umsatzsteuer-Identifikationsnummern (UID)», Stand November 2020, section «AT –
 * Österreichische UID», «Sample: U10223006» (the bmf.gv.at PDF now answers 404;
 * read via the Wayback Machine, 2026-10-25). The remaining numbers are a 7-digit identifier plus
 * its `(6 - Luhn residue) mod 10` check digit, computed by the algorithm. No
 * real VAT numbers. Cross-checked against python-stdnum `at/uid` with zero
 * divergences on validity and reason (AT VAT (UID)).
 *
 * Provenance: the values that were python-stdnum `at/uid` docstring numbers have
 * been replaced with algorithm-constructed synthetics (a docstring is not a
 * published authority example), so no vector here is copied from another library.
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic: `AT U12345675`. */
    public const PUBLISHED = 'U12345675';

    /** BMF sample (check digit 6): «Sample: U10223006», UID-Konstruktionsregeln, Stand November 2020. */
    public const BMF_SAMPLE = 'U10223006';

    /** Valid numbers: the letter U + 8 digits, the last a `(6 - Luhn) mod 10` check. */
    public const VALID = ['U12345675', 'U10223006', 'U67536525', 'U47112342', 'U99999993'];

    /**
     * Accepted input forms that normalize to the canonical `U########`: [input,
     * canonical]. Separators, whitespace, case and a leading `AT` prefix are
     * handled.
     */
    public const NORMALIZES = [
        ['ATU12345675', 'U12345675'],
        ['AT-U 1234.5675', 'U12345675'],
        ['atu12345675', 'U12345675'],
        ['U12345675', 'U12345675'],
    ];

    /** Valid structure, fails the check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['U85936586', 'U10223005'];

    /** A leading U and all digits, but the wrong count -> InvalidLength. */
    public const INVALID_LENGTH = ['U123456750', 'U8593658', 'U'];

    /**
     * Not `U` + digits with the alphabet otherwise intact: a non-digit in the tail,
     * a wrong leading letter, or an empty string -> InvalidFormat. A bare `U` is
     * in-alphabet but too short, so it is InvalidLength under the canonical guard
     * order (Validation and typed failures). `085936587` (nine digits, no leading U) and `U8593658U` (a U
     * in the tail) stay inside the {U, 0-9} alphabet and the length, so only the
     * U-prefix structure rejects them — each would otherwise reach the checksum.
     */
    public const INVALID_FORMAT = ['?', 'UU0000000', 'U8593658X', 'X85936587', '', '085936587', 'U8593658U'];
}
