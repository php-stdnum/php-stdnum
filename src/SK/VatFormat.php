<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\SK;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical ten digits; `Masked` hides all but the trailing digit;
 * `Separated` prepends the `SK` country code (`SK1122334455`), the standard
 * intra-EU presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
