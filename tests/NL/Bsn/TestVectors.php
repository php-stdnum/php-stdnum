<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\NL\Bsn;

/**
 * Dutch BSN (Burgerservicenummer) test corpus. The synthetic rows satisfy the
 * 11-test (elfproef) and were cross-checked against python-stdnum nl/bsn.
 * RvIG publishes 000000012 in its test BSN and A-number dataset. The
 * canonical form has nine digits, including zeros omitted by integer storage.
 */
final class TestVectors
{
    /**
     * Valid 9-digit BSNs (Σ (9−i)·dᵢ − d₈ ≡ 0 mod 11). `000000012` is RvIG's own
     * published test-BSN specimen.
     */
    public const VALID = ['111222333', '123456782', '000000012', '999999990'];

    /**
     * Accepted input forms that normalize to the canonical 9-digit value:
     * [input, canonical]. Separators/whitespace are stripped and a shorter
     * integer form is left-padded with zeros.
     */
    public const NORMALIZES = [
        ['1112.22.333', '111222333'],
        ['111 222 333', '111222333'],
        ['111-222-333', '111222333'],
        ['00000012', '000000012'],    // the 8-digit RvIG element form -> padded to 9
        ['00000012', '000000012'],    // one leading zero dropped -> restored
    ];

    /** Valid 9-digit structure, wrong check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['121222333', '123456789'];

    /** More than 9 digits -> InvalidLength. */
    public const INVALID_LENGTH = ['1112223334', '12345678901', '12'];

    /**
     * A non-digit, an empty input, or the all-zero value (which passes the
     * 11-test but is not an issued BSN) -> InvalidFormat.
     */
    public const INVALID_FORMAT = ['11122233X', '', '000000000'];
}
