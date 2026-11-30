<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\NL;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical 12-character string; `Masked` hides the 9-digit
 * identifier; `Separated` groups it as `NNNNNNNNN B NN`, spacing the identifier,
 * the literal `B`, and the two-digit subnumber.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
