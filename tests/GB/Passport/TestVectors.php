<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Tests\GB\Passport;

/** Synthetic structural patterns; no actual passport or holder is represented. */
final class TestVectors
{
    public static function expectations(): array
    {
        return json_decode(file_get_contents(__DIR__.'/expectations.generated.json'), true, flags: JSON_THROW_ON_ERROR);
    }
}
