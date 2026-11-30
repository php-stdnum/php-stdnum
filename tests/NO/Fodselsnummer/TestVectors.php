<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\NO\Fodselsnummer;

/** Official future illustrations and independent synthetic ordinary specimens. */
final class TestVectors
{
    public const VALID = [
        '01010000110', '02013299997', '02013299903', '02013299806',
        '30108299920', '30108299939', '20036914700',
    ];

    public const INVALID = [
        '01010000111', '41010000023', '41814061033', '00000000000',
        '010100 00110', '０１０１００００１１０',
    ];
}
