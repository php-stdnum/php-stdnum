<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\EE\Vat;

/**
 * Estonian VAT (KMKR) test corpus. `123456780` and `100000007` are the
 * algorithm-constructed synthetics, re-derived here by this library's
 * own weighted mod-10 check. The rest are algorithm-constructed. No real VAT
 * numbers.
 *
 * Cross-checked against python-stdnum `ee/kmkr` — zero divergences (EE VAT).
 *
 * Provenance: the values that were python-stdnum `ee/kmkr` docstring numbers have
 * been replaced with algorithm-constructed synthetics (a docstring is not a
 * published authority example), so no vector here is copied from another library.
 */
final class TestVectors
{
    /** algorithm-constructed synthetic. */
    public const PUBLISHED = '123456780';

    /** Valid on both php-stdnum and python-stdnum (anchors + algorithm-constructed synthetics). */
    public const VALID = ['123456780', '100000007', '100123450', '200998873'];

    /**
     * Accepted input forms that normalize to the canonical digits: [input,
     * canonical]. Separators, whitespace and a leading `EE` prefix are handled.
     */
    public const NORMALIZES = [
        ['EE123456780', '123456780'],
        ['EE 123 456 780', '123456780'],
        ['ee-123456780', '123456780'],
        ['123456780', '123456780'],
    ];

    /** Wrong weighted mod-10 check digit -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['151308158', '164298751'];

    /** Not nine digits -> InvalidLength. */
    public const INVALID_LENGTH = ['16429875', '1234567800'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['16429875A', ''];
}
