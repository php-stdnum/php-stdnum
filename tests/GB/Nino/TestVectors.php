<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\GB\Nino;

/**
 * Synthetic vectors constructed independently from the cited issuer provisions.
 * Synthetic inputs, except the Brreg/BSV explicitly worked formation illustrations.
 * No input was queried at an authority; these establish structure only.
 */
final class TestVectors
{
    public const VALID = [
        'AB123456A',
        'AB000000D',
        'OA123456A',
        'PY123456B',
        'PZ999999C',
    ];

    public const INVALID_COMPONENT = [
        'AO123456A',
        'AB123456E',
        'QQ123456A',
        'DA123456A',
        'FA123456A',
        'IA123456A',
        'QA123456A',
        'UA123456A',
        'VA123456A',
        'AD123456A',
        'AF123456A',
        'AI123456A',
        'AQ123456A',
        'AU123456A',
        'AV123456A',
        'BG123456A',
        'GB123456A',
        'KN123456A',
        'NK123456A',
        'NT123456A',
        'TN123456A',
        'ZZ123456A',
    ];

    public const INVALID_LENGTH = [
        'AB12345A',
        'AB1234567A',
    ];

    public const INVALID_FORMAT = [
        '   ',
        'AB12345!A',
        'AB12345CA',
        '123456789',
        'AB１２３４５６A',
    ];

}
