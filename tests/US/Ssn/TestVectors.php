<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\US\Ssn;

/**
 * Synthetic vectors constructed independently from the cited issuer provisions.
 * Synthetic inputs, except the Brreg/BSV explicitly worked formation illustrations.
 * No input was queried at an authority; these establish structure only.
 */
final class TestVectors
{
    public const VALID = [
        '001010001',
        '665010001',
        '667010001',
        '899999999',
        '734999999',
    ];

    public const INVALID_COMPONENT = [
        '000010001',
        '666010001',
        '900010001',
        '999010001',
        '001000001',
        '001010000',
    ];

    public const INVALID_LENGTH = [
        '00101000',
        '0010100010',
    ];

    public const INVALID_FORMAT = [
        '00101000A',
        '００１０１０００１',
    ];

}
