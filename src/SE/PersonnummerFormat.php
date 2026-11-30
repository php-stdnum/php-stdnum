<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SE;

/**
 * Presentation formats for {@see Personnummer::format()}.
 *
 * `Raw` is the canonical 12-digit resolved string `YYYYMMDDNNNC`; `Masked` hides
 * the birth-date digits, keeping the serial and check as `********NNNC`;
 * `Separated` groups the number as `YYYYMMDD-NNNC`, the standard Swedish
 * long-form presentation (the century being explicit, the separator is always
 * `-`).
 */
enum PersonnummerFormat
{
    case Raw;
    case Masked;
    case Separated;
}
