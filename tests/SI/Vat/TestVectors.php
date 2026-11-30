<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\SI\Vat;

/**
 * Slovenian VAT (ID za DDV) test corpus. `30000009` and `40000001` are
 * algorithm-constructed synthetic anchors (VIES-unassigned). No official
 * checksum-valid example is published (the EU specimen `12345678` is in fact
 * checksum-invalid — SI VAT), so every number is algorithm-constructed. No
 * real VAT numbers. Cross-checked against python-stdnum `si/ddv` with zero
 * divergences.
 *
 * The boundary vectors lock the two mod-11 special cases (and guard against the
 * inverted EMŠO convention, SI VAT): `10000020` has a weighted remainder of 1
 * (check digit 0), and `1000007…` has a weighted remainder of 0 (no check digit
 * was ever issued for that base, so every eighth digit is rejected).
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic anchor. */
    public const PUBLISHED = '30000009';

    /**
     * Valid numbers (weighted mod-11 check). `10000020` exercises the
     * remainder-1 → check-digit-0 special case.
     */
    public const VALID = ['30000009', '40000001', '10000020'];

    /**
     * Accepted input forms that normalize to the canonical eight digits: [input,
     * canonical]. Separators, whitespace and a leading `SI` prefix are handled.
     */
    public const NORMALIZES = [
        ['SI30000009', '30000009'],
        ['SI 3000 0009', '30000009'],
        ['30000009', '30000009'],
    ];

    /**
     * Fails the weighted mod-11 check -> InvalidChecksum. `10000070` is the
     * remainder-0 base (never issued), rejected for any check digit.
     */
    public const INVALID_CHECKSUM = ['73554810', '10000070'];

    /**
     * Not eight digits (and non-zero-leading) -> InvalidLength. The leading-zero
     * case is a format error, not a length error (see INVALID_FORMAT).
     */
    public const INVALID_LENGTH = ['7355481', '300000099'];

    /**
     * Not all digits, or a leading zero (FURS: first digit ≠ 0), empty included
     * -> InvalidFormat.
     */
    public const INVALID_FORMAT = ['01234567', '7355481A', ''];
}
