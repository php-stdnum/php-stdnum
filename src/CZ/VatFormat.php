<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\CZ;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical 8-, 9- or 10-digit string; `Masked` hides all but the
 * trailing check digit; `Separated` prepends the `CZ` country code
 * (`CZ81716753`), the standard intra-EU presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
