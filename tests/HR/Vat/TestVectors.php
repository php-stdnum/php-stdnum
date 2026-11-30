<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\HR\Vat;

/**
 * Croatian VAT (OIB) test corpus. `70000000004` is an algorithm-constructed
 * synthetic anchor (VIES-unassigned, checksum-valid); the OECD specimen
 * `12345678910` is in fact NOT checksum-valid (HR VAT), so no official
 * checksum-valid example exists and every number is constructed by the ISO 7064
 * Mod 11,10 algorithm. No real OIBs. Cross-checked against python-stdnum `hr/oib`
 * with zero divergences.
 */
final class TestVectors
{
    /** Algorithm-constructed synthetic anchor. */
    public const PUBLISHED = '70000000004';

    /**
     * Valid numbers (ISO 7064 Mod 11,10 check). `00000000001` exercises the
     * leading-zero case: the OIB's ten digits are randomly chosen with no
     * positional constraint (sourced-as-unconstrained, HR VAT).
     */
    public const VALID = ['70000000004', '12345678903', '00000000001'];

    /**
     * Accepted input forms that normalize to the canonical eleven digits: [input,
     * canonical]. Separators, whitespace and a leading `HR` prefix are handled.
     */
    public const NORMALIZES = [
        ['HR70000000004', '70000000004'],
        ['HR 70000000004', '70000000004'],
        ['70000000004', '70000000004'],
    ];

    /** Valid structure, fails the ISO 7064 Mod 11,10 check -> InvalidChecksum. */
    public const INVALID_CHECKSUM = ['40756293286', '12345678900'];

    /** Not eleven digits -> InvalidLength. */
    public const INVALID_LENGTH = ['4075629328', '700000000041'];

    /** Not all digits (empty included) -> InvalidFormat. */
    public const INVALID_FORMAT = ['4075629328A', ''];
}
