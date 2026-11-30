<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\FI\Vat;

/**
 * Finnish VAT (ALV nro) test corpus. `30000001` is an algorithm-constructed
 * synthetic anchor (VIES-unassigned); the other numbers have their
 * weighted mod-11 check computed by the algorithm. No real VAT numbers.
 * Cross-checked against python-stdnum `fi/alv` with zero divergences on validity
 * and reason (FI VAT (ALV nro)).
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic anchor. */
    public const PUBLISHED = '30000001';

    /** Valid numbers (check by the weighted mod-11 algorithm). */
    public const VALID = ['30000001', '12345671', '98765430'];

    /**
     * Accepted input forms that normalize to the canonical eight digits: [input,
     * canonical]. Separators, whitespace, the Y-tunnus hyphen and a leading `FI`
     * prefix are handled.
     */
    public const NORMALIZES = [
        ['FI30000001', '30000001'],
        ['FI 3000000-1', '30000001'],
        ['30000001', '30000001'],
    ];

    /** Valid structure, fails the mod-11 check -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['29778655', '12345670'];

    /** Eight digits but the wrong count -> InvalidLength. */
    public const INVALID_LENGTH = ['2977865', '300000010'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['2977865A', ''];
}
