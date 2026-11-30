<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\AU\Abn;

/**
 * Synthetic vectors constructed independently from the cited issuer provisions.
 * Synthetic inputs, except the Brreg/BSV explicitly worked formation illustrations.
 * No input was queried at an authority; these establish structure only.
 */
final class TestVectors
{
    public const VALID = [
        '18123456789',
        '80000000001',
        '29123400000',
    ];

    public const INVALID_CHECKSUM = [
        '18123456788',
    ];

    public const INVALID_LENGTH = [
        '1812345678',
        '181234567890',
    ];

    public const INVALID_FORMAT = [
        '1812345678A',
        '１８１２３４５６７８９',
    ];

}
