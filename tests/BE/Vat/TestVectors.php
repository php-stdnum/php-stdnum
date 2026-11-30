<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\BE\Vat;

/**
 * Belgian VAT (ondernemingsnummer) test corpus. `0700000005` is an
 * algorithm-constructed synthetic anchor (VIES-unassigned); the other
 * numbers have their mod-97 check computed by the algorithm (0-series and the
 * post-2023 1-series). No real VAT numbers. Cross-checked against python-stdnum
 * `be/vat` — agreement on validity and reason, save the one all-zero divergence
 * pinned in the oracle corpus (BE VAT (ondernemingsnummer)).
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic anchor; legacy 9-digit `700000005` -> `0700000005`. */
    public const PUBLISHED = '0700000005';

    /** Valid numbers (check by the mod-97 algorithm): 0-series and 1-series. */
    public const VALID = ['0700000005', '0424242465', '0999999922', '0123456749', '1000000021'];

    /**
     * Accepted input forms that normalize to the canonical 10 digits: [input,
     * canonical]. Separators, whitespace, a leading `BE` prefix, the written
     * `(0)` convention and the legacy 9-digit form (zero-padded) are handled.
     */
    public const NORMALIZES = [
        ['BE0700000005', '0700000005'],
        ['BE 0700.000.005', '0700000005'],
        ['700000005', '0700000005'],
        ['(0)424242465', '0424242465'],
    ];

    /** Valid structure, fails the mod-97 check -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['0431150351', '1700000005'];

    /**
     * KBO-adjudicated structural seams. A two-digit control field admits
     * TWO solutions to `(body + control) mod 97 == 0` whenever `body mod 97` is
     * 0, 95 or 96 -- and only one of each pair is producible, because the control
     * is `97 - (body mod 97)` with range `01..97`.
     *
     * KBO distinguishes the two outcomes directly, which is what makes these
     * evidence rather than inference (queried 2026-07-20):
     *
     *   0314590400 ONGELDIG        0314590497 NIET TOEGEWEZEN   (body mod 97 = 0)
     *   0314590299 ONGELDIG        0314590202 NIET TOEGEWEZEN   (body mod 97 = 95)
     *   0314590398 ONGELDIG        0314590301 NIET TOEGEWEZEN   (body mod 97 = 96)
     *
     * "ONGELDIG" is the authority calling the number malformed; "NIET TOEGEWEZEN"
     * is it calling the companion well-formed but unallocated -- which a format
     * validator is right to accept. A review found the `00` seam; `98` and `99`
     * are the same defect at the other end of the wrap.
     */
    public const AUTHORITY_ONGELDIG = ['0314590400', '0314590299', '0314590398'];

    /** The structurally valid, merely unallocated companions. Must be accepted. */
    public const AUTHORITY_NIET_TOEGEWEZEN = ['0314590497', '0314590202', '0314590301'];

    /**
     * A leading digit other than 0/1 that is not an establishment-unit number ->
     * InvalidComponent: `2700000005` fails that number's mod-97 complement and `9…` is
     * outside its 2..8 range. A well-formed establishment unit is a declared class
     * instead (tests/Registry/UnsupportedIdentifierClassTest.php).
     */
    public const INVALID_COMPONENT = ['2700000005', '9700000005'];

    /** All digits but the wrong count -> InvalidLength. */
    public const INVALID_LENGTH = ['12345678', '07000000051'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['O700000005', ''];
}
