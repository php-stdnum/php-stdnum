<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CY;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical eight-digits-plus-letter string; `Masked` hides all but
 * the trailing check letter; `Separated` prepends the `CY` country code
 * (`CY00112233T`), the standard intra-EU presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
