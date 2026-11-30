<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SE;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical 12-digit string; `Masked` hides the organisation number
 * and shows only the trailing group digits; `Separated` groups it as
 * `NNNNNN-NNNN 01`, the Swedish organisationsnummer presentation followed by the
 * VAT group suffix.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
