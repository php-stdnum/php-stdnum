<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NL;

/**
 * Presentation formats for {@see Bsn::format()}.
 *
 * `Raw` is the canonical 9-digit string; `Masked` keeps the first and last digit,
 * hiding the middle seven; `Separated` groups the digits as `NNNN.NN.NNN`, the
 * common Dutch presentation.
 */
enum BsnFormat
{
    case Raw;
    case Masked;
    case Separated;
}
