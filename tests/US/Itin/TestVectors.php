<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\US\Itin;

/**
 * Synthetic vectors constructed independently from the cited issuer provisions.
 * Synthetic inputs, except the Brreg/BSV explicitly worked formation illustrations.
 * No input was queried at an authority; these establish structure only.
 */
final class TestVectors
{
    public const VALID = [
        '900500000',
        '999659999',
        '900700000',
        '999889999',
        '900900000',
        '999929999',
        '900940000',
        '999999999',
    ];

    public const INVALID_COMPONENT = [
        '900490001',
        '900660001',
        '900690001',
        '900890001',
        '900930001',
        '899500001',
    ];

    public const INVALID_LENGTH = [
        '90050000',
        '9005000000',
    ];

    public const INVALID_FORMAT = [
        '90050000A',
    ];

}
