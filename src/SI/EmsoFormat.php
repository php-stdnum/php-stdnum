<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SI;

/**
 * Presentation formats for {@see Emso::format()}.
 *
 * `Raw` is the canonical 13-digit string; `Masked` hides every digit.
 */
enum EmsoFormat
{
    case Raw;
    case Masked;
}
