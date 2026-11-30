<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\Global\Cfi;

/**
 * Source-first vectors, authored independently of the CFI implementation.
 *
 * ISO 10962:2021 edition 5 is current (ISO catalogue, confirmed 2026-10-14).
 * SIX's current ESXXXX sheet supplies VNRE / TU / OPF / BRNM at positions 3..6.
 * ESVUFR is also an explicit ISO/TC 68 example; the other combinations below
 * are synthetic, not claims about issued instruments. SIX's ESXXXX, EMXXXX
 * and MMXXXX labels show contextual X/M usage, not wildcard input syntax.
 *
 * @link https://www.iso.org/standard/81140.html
 * @link https://www.six-group.com/dam/download/financial-information/data-center/cfi/cfi-20210507-current.xlsx
 * @link https://committee.iso.org/sites/tc68/home/news/content-left-area/news-and-updates/add-a-post-5.html
 */
final class TestVectors
{
    public const OFFICIAL_EXAMPLE = 'ESVUFR';

    public const LEXICAL = ['ESVUFR', 'ESNTPB', 'ESEUON', 'ESXXXX', 'EMXXXX', 'MMXXXX', 'XXXXXX', 'QZAMXY', 'AAAAAA', 'ZZZZZZ'];

    /**
     * Independent Python unsigned-integer mulberry32 calculation, four draws:
     * state=(state+0x6d2b79f5)&0xffffffff;
     * t=((state^(state>>15))*(state|1))&0xffffffff;
     * t=(t^((t+((t^(t>>7))*(t|61)))&0xffffffff))&0xffffffff;
     * draw=(t^(t>>14))&0xffffffff;
     * index=(draw*len(alphabet))>>32, for VNRE, TU, OPF, BRN in that order.
     * This is a reproducible reference calculation, not a call to the PHP Faker.
     *
     * @var array<int, string>
     */
    public const FAKER = [
        0 => 'ESNTOB',
        1 => 'ESRTPN',
        2 => 'ESRTOR',
        42 => 'ESRTFN',
        73 => 'ESRUFB',
        2147483647 => 'ESNTPR',
        4294967295 => 'ESETFN',
        -1 => 'ESETFN',
        -42 => 'ESVTON',
        PHP_INT_MIN => 'ESNTOB',
        PHP_INT_MAX => 'ESETFN',
    ];
}
