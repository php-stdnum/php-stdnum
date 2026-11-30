<?php

declare(strict_types=1);

/*
 * SPDX-License-Identifier: MIT
 */

namespace Stdnum\IE;

/**
 * Presentation formats for {@see Vat::format()}.
 *
 * `Raw` is the canonical eight- or nine-character string; `Masked` hides all but
 * the trailing check letter(s); `Separated` prepends the `IE` country code
 * (`IE1234567T`), the standard intra-EU presentation.
 */
enum VatFormat
{
    case Raw;
    case Masked;
    case Separated;
}
