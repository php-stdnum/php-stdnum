<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\ES\Vat;

/**
 * Spanish VAT (NIF) test corpus, spanning the four control schemes. Every value
 * is algorithm-constructed, its control computed by the relevant algorithm
 * (`M1234567L` is a sequential-digit body). No real NIFs. Cross-checked against python-stdnum `es/nif` — full agreement on
 * validity and reason, no divergences.
 */
final class TestVectors
{
    /** Algorithm-constructed anchor: a CIF (legal entity). */
    public const PUBLISHED = 'B60637865';

    /** DNI (resident): a leading digit, mod-23 control over the first 8 digits. */
    public const VALID_DNI = ['12345678Z', '99999999R', '53668586H'];

    /** NIE (foreigner): X/Y/Z + 7 digits, X/Y/Z mapped to 0/1/2 for the mod-23 control. */
    public const VALID_NIE = ['X1234567L', 'X5596531X', 'X2592751F'];

    /** Special personal NIF (K/L/M): mod-23 control over the middle 7 digits. */
    public const VALID_KLM = ['M0200049H', 'M1234567L', 'K0000000T'];

    /**
     * CIF (legal entity): an org-type letter + 7 digits + control. Both control
     * presentations occur — a digit (`A98927205`, `B60637865`) and a letter
     * (`Q4670743F`, `J21544895` uses the digit form `5`).
     */
    public const VALID_CIF = ['A98927205', 'B60637865', 'J21544895', 'Q4670743F'];

    /**
     * The same CIF body accepts EITHER control form — the digit or its letter:
     * [digit form, letter form]. A different letter is invalid.
     */
    public const CIF_EITHER_CONTROL = ['A98927205', 'A9892720E'];

    /** Every valid form, for the top-level acceptance test. */
    public const VALID = [
        '12345678Z', '99999999R', '53668586H',
        'X1234567L', 'X5596531X', 'X2592751F',
        'M0200049H', 'M1234567L', 'K0000000T',
        'A98927205', 'B60637865', 'J21544895', 'Q4670743F',
    ];

    /**
     * Accepted input forms that normalize to the canonical 9-character value:
     * [input, canonical]. Separators, whitespace, a leading `ES` prefix and
     * lower case are all stripped/upcased.
     */
    public const NORMALIZES = [
        ['ESB60637865', 'B60637865'],
        ['ES B60637865', 'B60637865'],
        ['53668586-h', '53668586H'],
        ['x-1234567-l', 'X1234567L'],
    ];

    /** Right shape, wrong control character for DNI, NIE and CIF. X plus seven zeros requires T. */
    public const INVALID_CHECKSUM = ['53668586Z', 'X0000000A', 'B60637866', 'J21544896'];

    /** Right shape, wrong length -> InvalidLength. */
    public const INVALID_LENGTH = ['1234567Z', '123456789Z'];

    /**
     * Invalid leading character (I/O are not valid NIF starts), a non-digit in
     * the middle, or empty -> InvalidFormat.
     */
    public const INVALID_FORMAT = ['O1234567L', 'I1234567L', '1234567AZ', ''];
}
