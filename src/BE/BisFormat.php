<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BE;

/**
 * Presentation formats for {@see Bis::format()}.
 *
 * `Raw` is the canonical 11-digit string; `Masked` hides the birth-date digits,
 * keeping the order number and check as `******NNN.NN`; `Separated` groups the
 * number as `YY.MM.DD-NNN.NN`, the standard Belgian presentation shared with the
 * RRN (the `MM` group carries the `+20`/`+40` offset).
 */
enum BisFormat
{
    case Raw;
    case Masked;
    case Separated;
}
