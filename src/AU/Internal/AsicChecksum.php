<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\AU\Internal;

use Stdnum\Algorithm\Weighted;

/**
 * @internal
 *
 * ASIC's ACN control, expressly used for ARBN construction too: Datastream
 * Messages Specification v2.80, Appendix B, page 144 (au.acn, au.arbn).
 */
final class AsicChecksum
{
    private const WEIGHTS = [8, 7, 6, 5, 4, 3, 2, 1];

    /** The caller has checked at least eight leading ASCII digits. */
    public static function digit(#[\SensitiveParameter] string $body): int
    {
        return (10 - Weighted::sum($body, self::WEIGHTS) % 10) % 10;
    }
}
