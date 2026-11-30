<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LT;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical nine- or twelve-digit string; `Masked` hides all but the
 * trailing check digit; `Separated` prepends the `LT` country code
 * (`LT210000011`), the standard intra-EU presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
