<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\HU;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical eight digits; `Masked` hides all but the trailing check
 * digit; `Separated` prepends the `HU` country code (`HU71000000`), the standard
 * intra-EU presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
