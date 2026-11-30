<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DK;

/**
 * Presentation formats for {@see Cpr::format()}.
 *
 * `Raw` is the canonical 10-digit string; `Masked` hides the birth-date digits,
 * keeping the sequence as `******SSSS`; `Separated` groups the number as
 * `DDMMYY-SSSS`, the standard Danish presentation.
 */
enum CprFormat
{
    case Raw;
    case Masked;
    case Separated;
}
