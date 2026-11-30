<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Vies;

use RuntimeException;

/**
 * The cause {@see Vies} reports when the PSR-16 cache's `set()` returns `false`.
 *
 * PSR-16 defines the failure signal of `set()` as its return value — *"True on
 * success and false on failure"* — so a conforming store can fail a write without
 * throwing. {@see Vies} reports that failure exactly as it reports one that throws:
 * it counts a write failure and hands the observer this exception as the cause,
 * because there is no exception of the store's own to hand on. It never escapes
 * {@see Vies::verify()}, and the verdict is unchanged (docs/development/architecture.md#vat-and-online-verification).
 */
final class ViesCacheWriteRefusedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The PSR-16 cache returned false from set(): the VIES verdict was not stored.');
    }
}
