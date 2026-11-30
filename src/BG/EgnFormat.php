<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BG;

/**
 * Presentation formats for {@see Egn::format()}.
 *
 * `Raw` is the canonical 10-digit string; `Masked` hides the birth-date digits,
 * keeping the serial + check digit as `******SSSC`; `Separated` groups the
 * number as `YYMMDD-SSSC`, the common Bulgarian presentation.
 */
enum EgnFormat
{
    case Raw;
    case Masked;
    case Separated;
}
