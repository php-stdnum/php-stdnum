<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\US\Ein;

/**
 * Synthetic vectors constructed independently from the cited issuer provisions.
 * Synthetic inputs, except the Brreg/BSV explicitly worked formation illustrations.
 * No input was queried at an authority; these establish structure only.
 */
final class TestVectors
{
    public const VALID = [
        '201000001',
        '691000001',
        '001000001',
        '000000000',
        '999999999',
    ];

    public const INVALID_LENGTH = [
        '20100000',
        '2010000010',
    ];

    public const INVALID_FORMAT = [
        '20100000A',
        '20/1000001',
    ];

}
