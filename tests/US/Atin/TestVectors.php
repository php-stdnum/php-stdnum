<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\US\Atin;

/**
 * Synthetic vectors constructed independently from the cited issuer provisions.
 * Synthetic inputs, except the Brreg/BSV explicitly worked formation illustrations.
 * No input was queried at an authority; these establish structure only.
 */
final class TestVectors
{
    public const VALID = [
        '900930000',
        '999939999',
    ];

    public const INVALID_COMPONENT = [
        '900920001',
        '900940001',
        '899930001',
    ];

    public const INVALID_LENGTH = [
        '90093000',
        '9009300000',
    ];

    public const INVALID_FORMAT = [
        '90093000A',
    ];

}
