<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FI;

/**
 * Presentation formats for {@see Hetu::format()}.
 *
 * `Raw` is the canonical 11-character string `DDMMYYcIIIC` (the century marker
 * `c` is intrinsic, not a strippable separator, so there is no separator-free
 * form); `Masked` hides the birth-date digits, keeping the century marker,
 * individual number and control character as `******cIIIC`.
 */
enum HetuFormat
{
    case Raw;
    case Masked;
}
