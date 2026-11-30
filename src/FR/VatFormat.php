<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FR;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical 11-character string; `Masked` hides all but the last
 * three characters; `Separated` groups it as `KK NNN NNN NNN`, spacing the
 * two-character key and the SIREN in the customary three-digit blocks.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
