<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\Vies;

/**
 * Which half of the cache failed, for {@see Vies}'s degradation observer.
 *
 * The two are reported separately because they mean different things and a
 * consumer acts on them differently. A failing **read** costs a live VIES call
 * per verification and is the expensive one — VIES rate-limits, and the verifier
 * already has to handle 429. A failing **write** means the answer was obtained
 * but not retained, so the next identical verification will pay for it again. A
 * store that fails only on write reads as healthy from the read side.
 */
enum ViesCacheOperation: string
{
    /** `CacheInterface::get()` threw; the live query below it is the answer. */
    case Read = 'read';

    /** `CacheInterface::set()` threw or returned `false`; the verdict is correct but was not retained. */
    case Write = 'write';
}
