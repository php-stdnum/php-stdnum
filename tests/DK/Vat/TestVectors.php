<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\DK\Vat;

/**
 * Danish VAT (CVR) test corpus. `31000009` is an algorithm-constructed synthetic
 * anchor (VIES-unassigned); the other numbers have their weighted
 * mod-11 check computed by the algorithm. No real VAT numbers. Cross-checked
 * against python-stdnum
 * `dk/cvr`: agreement on validity and reason save one documented divergence —
 * the leading-zero permissive posture pinned in the oracle corpus (DK VAT (CVR)).
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic anchor. */
    public const PUBLISHED = '31000009';

    /** Valid numbers (check by the weighted mod-11 algorithm). */
    public const VALID = ['31000009', '10000009', '42883042', '20000007'];

    /**
     * Leading-zero eight-digit numbers that pass the mod-11 check. The primary
     * source states no non-zero-leading rule, so these are accepted (existence
     * deferred to VIES); `python-stdnum` rejects them via an unsourced format
     * guard (DK VAT (CVR)). `00000000` is the all-zero seam, like NL/BE.
     */
    public const VALID_LEADING_ZERO = ['00000019', '00000000'];

    /**
     * Accepted input forms that normalize to the canonical eight digits: [input,
     * canonical]. Separators, whitespace and a leading `DK` prefix are handled.
     */
    public const NORMALIZES = [
        ['DK31000009', '31000009'],
        ['DK 31 00 00 09', '31000009'],
        ['31000009', '31000009'],
    ];

    /** Valid structure, fails the mod-11 check -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['93479477', '10000008'];

    /** Eight digits but the wrong count -> InvalidLength. */
    public const INVALID_LENGTH = ['9347947', '310000099'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['9347947A', ''];
}
