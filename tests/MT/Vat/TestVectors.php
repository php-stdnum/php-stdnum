<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\MT\Vat;

/**
 * Maltese VAT test corpus. Every number is algorithm-constructed: `12345671` and
 * `17397327` are the anchors, their check computed by the weighted mod-37 check
 * (MT VAT).
 * No real VAT numbers.
 *
 * Cross-checked against python-stdnum `mt/vat`; the sole divergence is the
 * dropped leading-zero rule (see {@see PERMISSIVE_LEADING_ZERO}, pinned in
 * `tests/MT/Vat/VatTest.php`).
 *
 * Provenance: the values copied from python-stdnum `mt/vat` and from jsvat's test
 * list have been replaced with algorithm-constructed synthetics, so no vector here
 * is copied from another library.
 */
final class TestVectors
{
    /** algorithm-constructed synthetic. */
    public const PUBLISHED = '12345671';

    /** Valid on both php-stdnum and python-stdnum (anchors + algorithm-constructed synthetics). */
    public const VALID = ['12345671', '17397327', '10000034', '10137827'];

    /**
     * Accepted input forms that normalize to the canonical digits: [input,
     * canonical]. Separators, whitespace and a leading `MT` prefix are handled.
     */
    public const NORMALIZES = [
        ['MT 1234-5671', '12345671'],
        ['MT12345671', '12345671'],
        ['mt-12345671', '12345671'],
        ['12345671', '12345671'],
    ];

    /** Wrong weighted mod-37 check -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['14285252', '10000035'];

    /** Not eight digits -> InvalidLength. */
    public const INVALID_LENGTH = ['1428525', '123456710'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['1428525A', ''];

    /**
     * A checksum-valid number with a leading zero. python-stdnum rejects it
     * (InvalidFormat) via an unsourced first-digit-≠-0 rule on which the oracles
     * split 2–2; we accept it (MT VAT). Pinned in the VatTest, kept out of the
     * agreement-only corpus.
     */
    public const PERMISSIVE_LEADING_ZERO = '01000033';
}
