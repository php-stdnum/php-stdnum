<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\NO\DNummer;

/** Independent synthetic ordinary specimen; official +80 test months refused. */
final class TestVectors
{
    public const VALID = ['41010000023'];

    public const INVALID = [
        '41010000024', '01010000110', '41814061033', '41814065640',
        '41814075603', '41810021827', '41810025091', '41810034422',
        '40000000000', '410100 00023', '４１０１０００００２３',
    ];
}
