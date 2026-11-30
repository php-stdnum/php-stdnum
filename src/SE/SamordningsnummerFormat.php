<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SE;

/**
 * Presentation formats for {@see Samordningsnummer::format()}.
 *
 * `Raw` is the canonical 12-digit resolved string `YYYYMMDDNNNC` (with the day
 * field carrying its `+60` offset, `61..91`); `Masked` hides the birth-date digits
 * as `********NNNC`; `Separated` groups the number as `YYYYMMDD-NNNC`, the standard
 * Swedish long-form presentation (the century being explicit, the separator is
 * always `-`).
 */
enum SamordningsnummerFormat
{
    case Raw;
    case Masked;
    case Separated;
}
