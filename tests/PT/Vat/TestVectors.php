<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\PT\Vat;

/**
 * Portuguese VAT (NIF) test corpus. `111111110` is an algorithm-constructed synthetic; the other numbers have their weighted mod-11 check computed
 * by the algorithm. No real VAT numbers. Cross-checked against python-stdnum
 * `pt/nif` with zero divergences on validity and reason (PT VAT (NIF)).
 *
 * Provenance: the values that were python-stdnum `pt/nif` docstring numbers have
 * been replaced with algorithm-constructed synthetics (a docstring is not a
 * published authority example), so no vector here is copied from another library.
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic: `PT 111 111 110`. */
    public const PUBLISHED = '111111110';

    /** Valid numbers (check by the weighted mod-11 algorithm), spanning categories. */
    public const VALID = ['111111110', '123456789', '200800205', '999999990', '555555550'];

    /**
     * Accepted input forms that normalize to the canonical nine digits: [input,
     * canonical]. Separators, whitespace and a leading `PT` prefix are handled.
     */
    public const NORMALIZES = [
        ['PT111111110', '111111110'],
        ['PT 111 111 110', '111111110'],
        ['111.111.110', '111111110'],
        ['111111110', '111111110'],
    ];

    /** Valid structure, fails the mod-11 check -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['527820050', '555555551'];

    /** Nine digits but the wrong count -> InvalidLength. */
    public const INVALID_LENGTH = ['12345678', '1234567890'];

    /**
     * Not nine non-zero-leading digits: a non-digit, a leading zero (of any
     * length), or an empty string -> InvalidFormat.
     */
    public const INVALID_FORMAT = ['52782005X', '000000000', '012345678', ''];
}
