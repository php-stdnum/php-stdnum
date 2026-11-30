<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\NO\Organisasjonsnummer;

/**
 * Synthetic vectors constructed independently from the cited issuer provisions.
 * Synthetic inputs, except the Brreg/BSV explicitly worked formation illustrations.
 * No input was queried at an authority; these establish structure only.
 */
final class TestVectors
{
    public const VALID = [
        '100000008',
        '100000040',
        '100000091',
        '123456785',
    ];

    public const INVALID_CHECKSUM = [
        '100000009',
        '100000130',
        '100000131',
        '100000132',
        '100000133',
        '100000134',
        '100000135',
        '100000136',
        '100000137',
        '100000138',
        '100000139',
    ];

    public const INVALID_LENGTH = [
        '10000000',
        '1000000080',
    ];

    public const INVALID_FORMAT = [
        '10000000A',
    ];

}
