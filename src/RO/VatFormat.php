<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\RO;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical digit string; `Masked` hides all but the last two
 * digits; `Separated` prefixes the country code (`RO NNNNNNNN`), the customary
 * intracommunity presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
