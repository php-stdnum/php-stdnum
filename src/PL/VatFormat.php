<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PL;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical 10-digit string; `Masked` hides the identifying digits;
 * `Separated` groups them as `NNN-NNN-NN-NN`, the Polish presentation form.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
