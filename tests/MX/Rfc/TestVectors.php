<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\MX\Rfc;

/** Fixed source-backed examples and synthetic grammar probes, authored before comparison. */
final class TestVectors
{
    public const array GENERIC = ['XAXX010101000', 'XEXX010101000', 'EXTF900101NI1', 'EXT990101NI1'];

    /** SAT structure specimens, followed by opaque synthetic lexical values. */
    public const array ACCEPTED = [
        'XEXT990101NI4', 'EXT990101NI4',
        ...self::GENERIC,
        'ÑBC00010100A', 'ÑBCD00010100A', 'A&CD00010100A',
        'ABCD00022900A', 'ABCD01022900A', 'ABCD00023100A', 'ABC99043100A',
        'ABC000101000', 'ABCD991231ZZ9', 'ÑÑÑ00010100A', '&&&&00010100A',
    ];

    public const array REJECTED = [
        'ABC00010100B', 'ABCD00130100A', '0BCD00010100A', 'ABCD00010100Ñ',
        'ABC-000101-00A', 'ABC00000100A', 'ABCD00013200A', 'ABCD00010100&',
        'abc00010100A', 'ñBC00010100A', 'ABCD000101000A', 'ＡBCD00010100A',
        '002180032240946700', 'ABCD000101HDFXYZ09', 'AAAPA0001A', '27AAAPA0001A1Z5',
    ];
    // Standard fixture names consumed by the registry-driven boundary sweeps.
    public const VALID = self::ACCEPTED;

    public const INVALID = self::REJECTED;
}
