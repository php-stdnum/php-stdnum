<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BE;

/**
 * Presentation formats for {@see Rrn::format()}.
 *
 * `Raw` is the canonical 11-digit string; `Masked` hides the birth-date digits,
 * keeping the counter and check as `******NNN.NN`; `Separated` groups the number
 * as `YY.MM.DD-NNN.NN`, the common Belgian presentation.
 */
enum RrnFormat
{
    case Raw;
    case Masked;
    case Separated;
}
