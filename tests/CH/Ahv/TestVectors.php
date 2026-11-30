<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\CH\Ahv;

/**
 * Synthetic vectors constructed independently from the cited issuer provisions.
 * Synthetic inputs, except the Brreg/BSV explicitly worked formation illustrations.
 * No input was queried at an authority; these establish structure only.
 */
final class TestVectors
{
    public const VALID = [
        '7561234567897',
        '7563047500962',
        '7560000000002',
        '7569999999991',
        '7560000000040',
    ];

    public const INVALID_CHECKSUM = [
        '7561234567898',
    ];

    public const INVALID_COMPONENT = [
        '7550000000003',
    ];

    public const INVALID_LENGTH = [
        '756000000000',
        '75600000000022',
    ];

    public const INVALID_FORMAT = [
        '756000000000A',
        '756/0000/0000/02',
    ];

}
