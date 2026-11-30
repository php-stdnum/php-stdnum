<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\FI;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical eight-digit string; `Masked` hides all but the last two
 * digits; `Separated` groups it as `NNNNNNN-C`, the Finnish Y-tunnus
 * (Business ID) presentation with the check digit after a hyphen.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
