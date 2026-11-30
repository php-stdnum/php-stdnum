<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\LV;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical eleven-digit string; `Masked` hides all but the trailing
 * check digit; `Separated` prepends the `LV` country code (`LV52000000000`), the
 * standard intra-EU presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
