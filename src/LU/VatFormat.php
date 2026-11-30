<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LU;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical eight-digit string; `Masked` hides all but the trailing
 * two check digits; `Separated` prepends the `LU` country code (`LU70000015`),
 * the standard intra-EU presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
