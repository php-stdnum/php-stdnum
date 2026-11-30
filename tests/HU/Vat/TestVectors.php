<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\HU\Vat;

/**
 * Hungarian VAT (ANUM, közösségi adószám) test corpus. `71000000` and `70000007`
 * are algorithm-constructed synthetic anchors (VIES-unassigned), their
 * weighted mod-10 check computed by this library. `11111111` and `22222222` are
 * NAV's own published sample specimens (Online-Invoice API `queryTaxpayer.xml`
 * sample, github `nav-gov-hu/Online-Invoice`) — demonstration values, not real
 * assigned taxpayer numbers, but the authority's own worked examples. No real VAT numbers. Cross-checked against python-stdnum
 * `hu/anum` with zero divergences.
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic anchor. */
    public const PUBLISHED = '71000000';

    /**
     * Valid numbers (weighted mod-10 check). `11111111`/`22222222` are NAV's own
     * published sample specimens (Online-Invoice `queryTaxpayer.xml`). `00000000` exercises the affirmed permissive posture:
     * NAV declined to require a non-zero leading digit, so a `0…` number is
     * admissible (HU VAT).
     */
    public const VALID = ['71000000', '70000007', '11111111', '22222222', '00000000'];

    /**
     * Accepted input forms that normalize to the canonical eight digits: [input,
     * canonical]. Separators, whitespace and a leading `HU` prefix are handled.
     */
    public const NORMALIZES = [
        ['HU-71000000', '71000000'],
        ['HU 710 000 00', '71000000'],
        ['71000000', '71000000'],
    ];

    /** Valid structure, fails the weighted mod-10 check -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['89726387', '00000001'];

    /** Not eight digits -> InvalidLength. */
    public const INVALID_LENGTH = ['8972638', '710000003'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['8972638A', ''];
}
