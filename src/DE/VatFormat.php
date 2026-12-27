<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DE;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical 9-digit string; `Masked` hides all but the last two digits;
 * `Separated` groups them in threes (`NNN NNN NNN`).
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
