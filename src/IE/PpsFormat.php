<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IE;

/**
 * Presentation formats for {@see Pps::format()}.
 *
 * `Raw` is the canonical compacted string; `Masked` hides the seven leading
 * digits, keeping the check letter (and any second letter) as `*******L`.
 */
enum PpsFormat
{
    case Raw;
    case Masked;
}
