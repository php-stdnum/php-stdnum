<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\PT;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical nine-digit string; `Masked` hides all but the last
 * three digits; `Separated` groups it as `NNN NNN NNN`, the common Portuguese
 * NIF presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
