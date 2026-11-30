<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR;

/**
 * Presentation formats for {@see Nir::format()}.
 *
 * `Raw` is the canonical 15-character string; `Masked` keeps the leading sex
 * digit and the two check digits, hiding the rest; `Separated` groups the fields
 * as `S YY MM DD CCC OOO KK` (sex, year, month, department, commune, serial,
 * check).
 */
enum NirFormat
{
    case Raw;
    case Masked;
    case Separated;
}
