<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\EE;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical nine-digit string; `Masked` hides all but the trailing
 * check digit; `Separated` prepends the `EE` country code (`EE123456780`), the
 * standard intra-EU presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
