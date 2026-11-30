<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\DK;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical eight-digit string; `Masked` hides all but the last two
 * digits; `Separated` groups it as `NN NN NN NN`, the common Danish CVR
 * presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
