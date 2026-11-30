<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\GR;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical nine-digit string; `Masked` hides all but the last
 * three digits; `Separated` groups it as `NNN NNN NNN`, a common Greek ΑΦΜ
 * presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
