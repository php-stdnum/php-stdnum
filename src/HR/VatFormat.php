<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\HR;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical eleven digits; `Masked` hides all but the trailing check
 * digit; `Separated` prepends the `HR` country code (`HR70000000004`), the
 * standard intra-EU presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
