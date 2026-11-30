<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\BE;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical 10-digit string; `Masked` hides all but the last two
 * digits; `Separated` groups it as `NNNN.NNN.NNN`, the Crossroads Bank
 * presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
