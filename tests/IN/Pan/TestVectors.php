<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\IN\Pan;

/** Synthetic PAN structure only; the opaque issuer control is not calculated. */
final class TestVectors
{
    public const ACCEPTED = ['AAAPA0001A', 'ZZZTZ9999Z', 'AAACA0100Z'];

    public const REJECTED = ['AAAPA0000A', 'AAADA0001A', 'AAAA00001A', '27AAAPA0001A1Z0'];
    // Standard fixture names consumed by the registry-driven boundary sweeps.
    public const VALID = self::ACCEPTED;

    public const INVALID = self::REJECTED;
}
