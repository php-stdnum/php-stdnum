<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\AU\Arbn;

/**
 * Synthetic vectors constructed independently from the cited issuer provisions.
 * Synthetic inputs, except the Brreg/BSV explicitly worked formation illustrations.
 * No input was queried at an authority; these establish structure only.
 */
final class TestVectors
{
    public const VALID = [
        '123456780',
        '100000002',
        '876543216',
        '010000003',
    ];

    public const INVALID_CHECKSUM = [
        '123456781',
    ];

    public const INVALID_LENGTH = [
        '12345678',
        '1234567800',
    ];

    public const INVALID_FORMAT = [
        '12345678A',
    ];

}
