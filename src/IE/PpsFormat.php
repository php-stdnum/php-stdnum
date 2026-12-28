<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IE;

/**
 * Presentation formats for {@see Pps::format()}.
 *
 * `Raw` is the canonical compacted string; `Masked` hides every character.
 */
enum PpsFormat
{
    case Raw;
    case Masked;
}
